<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MobileSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WebSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_logout_during_authentication_prevents_followup_password_rotation(): void
    {
        config(['session.driver' => 'database']);
        $this->app->forgetInstance('session.store');
        $user = User::factory()->create();
        $this->browser($user);
        $id = app('session')->driver()->getId();
        $pending = true;
        DB::listen(function ($query) use (&$pending, $id) {
            if ($pending && str_contains($query->sql, 'users')) {
                $pending = false;
                DB::table('sessions')->where('id', $id)->delete();
            }
        });
        $this->postJson('/api/set_password', ['new_password' => 'new_password'])->assertUnauthorized();
        $this->assertNull($user->refresh()->password);
        $this->assertSame(0, $user->web_session_version);
        $this->assertDatabaseCount('sessions', 0);
    }

    public function test_two_simultaneous_first_password_requests_only_commit_once(): void
    {
        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('pcntl required');
        }

        \Illuminate\Support\Facades\Bus::fake();
        $user = User::factory()->create();
        User::updating(static fn () => usleep(150_000));
        DB::commit();
        DB::disconnect();
        $start = microtime(true) + 0.3;
        $children = [];
        foreach (['first_password', 'second_password'] as $password) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                $this->browser($user);
                while (microtime(true) < $start) {
                    usleep(1000);
                }
                $response = $this->postJson('/api/set_password', ['new_password' => $password]);
                exit($response->status() === 401 ? 1 : ($response->json('code') === 200 ? 0 : 2));
            }
            $this->assertGreaterThan(0, $pid);
            $children[] = $pid;
        }

        try {
            $results = [];
            foreach ($children as $pid) {
                pcntl_waitpid($pid, $status);
                $results[] = pcntl_wifexited($status) ? pcntl_wexitstatus($status) : -1;
            }
            sort($results);
            $this->assertSame([0, 1], $results);
            $this->assertSame(1, $user->refresh()->web_session_version);
        } finally {
            $user->delete();
        }
    }

    public function test_hourly_pruning_is_batched_and_idempotent(): void
    {
        $this->freezeTime();
        config(['session.driver' => 'database', 'session.lifetime' => 43200]);
        $cutoff = now()->subDays(30)->timestamp;
        $user = User::factory()->create();
        app(MobileSessionService::class)->create($user, 'test', 'test', '1');
        DB::table('sessions')->insert(array_map(fn ($i) => [
            'id' => 'session-'.$i, 'payload' => '', 'last_activity' => $cutoff + ($i === 1002 ? 1 : 0),
            'user_id' => $i % 2 ? null : $user->id,
        ], range(1, 1002)));
        $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->firstWhere('description', 'web-sessions:prune');
        $this->assertTrue($event->withoutOverlapping);
        $event->run($this->app);
        $event->run($this->app);
        $this->assertDatabaseCount('sessions', 1);
        $this->assertDatabaseHas('sessions', ['id' => 'session-1002']);
        $this->assertDatabaseCount('mobile_sessions', 1);
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_late_request_cannot_extend_a_session_past_the_idle_limit(): void
    {
        config(['session.driver' => 'database', 'session.lifetime' => 43200]);
        $this->app->forgetInstance('session.store');
        $this->freezeTime();
        $this->browser(User::factory()->create());
        $store = app('session')->driver();
        $id = $store->getId();
        $late = clone $store->getHandler();
        $payload = $late->read($id);
        $this->travel(30)->days();
        $late->write($id, $payload);
        $this->assertTrue(request()->attributes->get('stale_session'));
        $this->assertSame('', $late->read($id));
    }

    public function test_csrf_reinitialization_does_not_reuse_a_logged_out_id(): void
    {
        config(['session.driver' => 'database']);
        $this->app->forgetInstance('session.store');
        $this->browser(User::factory()->create());
        $store = app('session')->driver();
        $id = $store->getId();
        $late = clone $store->getHandler();
        $payload = $late->read($id);
        DB::table('sessions')->where('id', $id)->delete();
        $this->getJson('/sanctum/csrf-cookie')->assertNoContent();
        $this->assertDatabaseCount('sessions', 1);
        $this->assertDatabaseMissing('sessions', ['id' => $id]);
        $late->write($id, $payload);
        $this->assertDatabaseMissing('sessions', ['id' => $id]);
        $this->assertTrue(request()->attributes->get('stale_session'));
    }

    public function test_delayed_session_save_cannot_restore_logged_out_identity(): void
    {
        config(['session.driver' => 'database']);
        $this->app->forgetInstance('session.store');
        $this->browser(User::factory()->create());
        $store = app('session')->driver();
        $id = $store->getId();
        $late = clone $store->getHandler();
        $payload = $late->read($id);
        $this->assertNotEmpty($payload);
        $this->postJson('/api/logout')->assertJsonPath('code', 200);
        $late->write($id, $payload);
        $this->assertDatabaseMissing('sessions', ['id' => $id]);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/session')->assertJsonPath('data.authenticated', false);
    }

    public function test_migration_does_not_expand_permissions_or_replace_current_user(): void
    {
        $this->travelTo(now()->parse('2027-01-01'));
        $admin = User::factory()->create(['admin' => 99, 'password' => 'set']);
        $pair = ['binggan' => $admin->binggan, 'legacy_token' => $admin->createToken('limited', ['forum_admin'])->plainTextToken];
        $this->browser()->postJson('/api/session/migrate', $pair)->assertUnauthorized();
        $old = $admin->createToken('web');
        $pair['legacy_token'] = $old->plainTextToken;
        $other = User::factory()->create();
        $this->browser($other)->postJson('/api/session/migrate', $pair)->assertJsonMissing(['code' => 200]);
        $this->assertAuthenticatedAs($other, 'web');
        $old->accessToken->forceFill(['created_at' => now()->subDays(30)])->save();
        $this->browser()->postJson('/api/session/migrate', $pair)->assertUnauthorized();
        $old->accessToken->forceFill(['created_at' => now(), 'expires_at' => now()])->save();
        $this->browser()->postJson('/api/session/migrate', $pair)->assertUnauthorized();
        $old->accessToken->delete();
        $this->browser()->postJson('/api/session/migrate', $pair)->assertUnauthorized();
    }

    public function test_no_anonymous_cookie_or_untrusted_writes(): void
    {
        $this->getJson('/api/session')->assertJsonPath('data.authenticated', false)->assertCookieMissing(config('session.cookie'));
        $this->postJson('/api/login')->assertForbidden();
        $this->browser()->withHeader('Origin', 'https://untrusted.test')->postJson('/api/user/register')->assertForbidden();
        $this->browser()->withToken('invalid')->postJson('/api/invite/redeem')->assertForbidden();
    }

    public function test_legacy_pair_is_reusable_only_before_beijing_cutoff(): void
    {
        $this->travelTo(now()->parse('2027-01-31T15:59:59Z')->setTimezone(config('app.timezone')));
        $user = User::factory()->create();
        $old = $user->createToken('legacy', ['normal']);
        $pair = ['legacy_token' => $old->plainTextToken, 'binggan' => $user->binggan];
        $this->browser()->postJson('/api/session/migrate', ['binggan' => 'other'] + $pair)->assertUnauthorized();
        $ids = [];
        foreach ([1, 2] as $i) {
            $this->browser()->postJson('/api/session/migrate', $pair)->assertExactJson(['code' => 200]);
            $this->assertAuthenticatedAs($user, 'web');
            $ids[] = session('partition');
        }
        $this->assertNotSame(...$ids);
        $this->assertNull($old->accessToken->fresh()->last_used_at);
        $this->travel(1)->seconds();
        $this->browser()->postJson('/api/session/migrate', $pair)->assertStatus(410);
        $this->withToken($old->plainTextToken)->postJson('/api/user/show')->assertUnauthorized();
    }

    public function test_mobile_credential_wins_and_legacy_pat_cannot_authorize(): void
    {
        $user = User::factory()->create();
        $mobile = User::factory()->create();
        $session = app(MobileSessionService::class)->create($mobile, 'test', 'test', '1');
        $this->browser($user)->withToken($session['access_token'])->postJson('/api/user/show', ['binggan' => $mobile->binggan])
            ->assertJsonPath('code', 200)->assertJsonMissingPath('data.own_binggan');
        $this->browser($user)->withToken('bad')->postJson('/api/logout-all')->assertUnauthorized();
        $this->browser($user)->withToken($user->createToken('web')->plainTextToken)->postJson('/api/logout-all')->assertStatus(\App\Services\WebSession::migrationOpen() ? 409 : 401);
        $this->assertSame(0, $user->fresh()->web_session_version);
    }

    public function test_forum_permission_transfer_revokes_both_owners_and_rejects_malformed_scopes(): void
    {
        $before = User::factory()->admin()->create();
        $after = User::factory()->admin()->create();
        $record = new \App\Models\Admin;
        $record->forceFill(['name' => 'tester', 'user_id' => $before->id, 'forums' => ['3']])->save();
        $this->assertSame([3], $before->refresh()->managedForumIds());
        $this->browser($before);
        $before->createToken('web');
        $after->createToken('web');
        $record->forceFill(['user_id' => $after->id, 'forums' => ['invalid' => 3]])->save();
        $this->getJson('/api/session')->assertJsonPath('data.authenticated', false);
        $this->assertSame([], $after->refresh()->managedForumIds());
        $this->assertSame(1, $after->web_session_version);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_role_change_revokes_all_three_kinds_of_credentials(): void
    {
        $user = User::factory()->admin()->create();
        $this->browser($user);
        $mobile = app(MobileSessionService::class)->create($user, 'test', 'test', '1');
        $user->createToken('web');
        $user->forceFill(['admin' => 0])->save();
        $this->getJson('/api/session')->assertJsonPath('data.authenticated', false);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->postJson('/api/mobile/token/refresh', ['refresh_token' => $mobile['refresh_token']])->assertUnauthorized();
    }

    public function test_wrong_context_or_password_does_not_revoke_sessions(): void
    {
        $user = User::factory()->admin()->create();
        $this->browser($user)->withHeader('X-Login-Context', 'another')->postJson('/api/set_password', ['new_password' => 'password'])->assertStatus(409);
        $this->browser($user)->postJson('/api/set_password', ['old_password' => 'incorrect', 'new_password' => 'password'])->assertJsonMissing(['code' => 200]);
        $this->assertSame(0, $user->fresh()->web_session_version);
        $this->browser($user)->postJson('/api/user/show', ['initialize' => true])->assertJsonPath('data.own_binggan', $user->binggan)
            ->assertJsonMissingPath('data.binggan.web_session_version');
    }

    public function test_database_session_idle_and_absolute_deadlines_and_version(): void
    {
        config(['session.driver' => 'database', 'session.lifetime' => 43200]);
        $this->app->forgetInstance('session.store');
        $user = User::factory()->create()->fresh();
        foreach (['idle', 'absolute', 'version', 'missing', 'active'] as $case) {
            if ($case === 'active') {
                $user->forceFill(['password' => 'set'])->save();
            }
            $this->browser($user);
            $session = app('session')->driver();
            $this->assertDatabaseHas('sessions', ['id' => $session->getId()]);
            $id = $session->getId();
            $session->start();
            if ($case === 'missing') {
                $session->forget('version');
            }
            if ($case === 'version') {
                $session->put('version', 1);
            }
            $session->put('started', now()->subDays(180)->timestamp);
            if ($case !== 'absolute' && $case !== 'active') {
                $session->put('started', now()->subDays(29)->timestamp);
            }
            $session->save();
            DB::table('sessions')->where('id', $id)->update(['last_activity' => now()->subDays($case === 'idle' ? 30 : 1)->timestamp]);
            $session->flush();
            $this->app['auth']->forgetGuards();
            $this->getJson('/api/session')->assertJsonPath('data.authenticated', $case === 'active');
            if ($case === 'active') {
                $this->assertSame(now()->timestamp, DB::table('sessions')->where('id', $id)->value('last_activity'));
            }
        }
    }
}
