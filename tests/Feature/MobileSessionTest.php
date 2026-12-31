<?php

namespace Tests\Feature;

use App\Common\ResponseCode;
use App\Jobs\ProcessUserActive;
use App\Models\MobileSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class MobileSessionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake([ProcessUserActive::class]);
        $this->user = User::factory()->create(['binggan' => 'MobileCookie']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_login_creates_hashed_session_and_one_hour_android_access_token(): void
    {
        CarbonImmutable::setTestNow('2026-07-18 10:00:00');
        $data = $this->login();
        $session = MobileSession::firstOrFail();
        $accessToken = PersonalAccessToken::firstOrFail();

        $this->assertSame('MobileCookie', $data['binggan']);
        $this->assertStringStartsWith($session->id.'.', $data['refresh_token']);
        $this->assertSame(hash('sha256', 'install-123'), $session->installation_id_hash);
        $this->assertNotSame(explode('.', $data['refresh_token'], 2)[1], $session->refresh_token_hash);
        $this->assertSame('android', $accessToken->client_type);
        $this->assertSame($session->id, $accessToken->mobile_session_id);
        $this->assertTrue($accessToken->expires_at->equalTo(CarbonImmutable::now()->addHour()));
        $this->assertTrue($session->idle_expires_at->equalTo(CarbonImmutable::now()->addDays(30)));
        $this->assertMatchesRegularExpression('/Z$/', $data['access_expires_at']);
        $this->assertMatchesRegularExpression('/Z$/', $data['idle_expires_at']);
        $this->assertTrue(CarbonImmutable::parse($data['access_expires_at'])->equalTo(CarbonImmutable::now()->addHour()));
        $this->assertTrue(CarbonImmutable::parse($data['idle_expires_at'])->equalTo(CarbonImmutable::now()->addDays(30)));
        $this->assertArrayNotHasKey('absolute_expires_at', $data);
        Bus::assertDispatched(ProcessUserActive::class);
    }

    public function test_login_preserves_admin_abilities(): void
    {
        $this->user->forceFill(['password' => hash('sha256', 'secret'.config('app.password_salt')), 'admin' => 99])->save();
        $this->login();

        $this->assertSame(
            ['forum_admin', 'admin', 'senior_admin', 'super_admin'],
            PersonalAccessToken::firstOrFail()->abilities,
        );
    }

    public function test_login_rejects_wrong_password_and_banned_user(): void
    {
        $this->user->forceFill([
            'password' => hash('sha256', 'right'.config('app.password_salt')),
        ])->save();
        $this->postJson('/api/mobile/login', $this->loginPayload(['password' => 'wrong']))
            ->assertJson(['code' => ResponseCode::USER_PASSWORD_ERROR]);
        $this->assertDatabaseCount('mobile_sessions', 0);

        $this->user->forceFill(['is_banned' => true])->save();
        $this->postJson('/api/mobile/login', $this->loginPayload(['password' => 'right']))
            ->assertJson(['code' => ResponseCode::USER_BANNED]);
        $this->assertDatabaseCount('mobile_sessions', 0);
    }

    public function test_web_login_establishes_session_without_pat(): void
    {
        Bus::fake([ProcessUserActive::class]);
        $this->user->forceFill(['password' => hash('sha256', 'secret'.config('app.password_salt')), 'admin' => 20])->save();

        $this->browser()->postJson('/api/login', ['binggan' => $this->user->binggan, 'password' => 'secret'])
            ->assertOk()
            ->assertJson(['code' => ResponseCode::SUCCESS]);

        $this->assertAuthenticatedAs($this->user, 'web');
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_refresh_rotates_both_tokens_and_deletes_only_session_access_tokens(): void
    {
        $oldRefresh = $this->login()['refresh_token'];
        $oldMobileTokenId = PersonalAccessToken::where('client_type', 'android')->value('id');
        $otherSession = $this->login(['installation_id' => 'other-install']);
        $otherSessionId = explode('.', $otherSession['refresh_token'], 2)[0];
        $webTokenId = $this->user->createToken('web')->accessToken->id;

        $newData = $this->postJson('/api/mobile/token/refresh', ['refresh_token' => $oldRefresh])
            ->assertOk()
            ->assertJson(['code' => ResponseCode::SUCCESS])
            ->json('data');

        $this->assertNotSame($oldRefresh, $newData['refresh_token']);
        $this->assertMatchesRegularExpression('/Z$/', $newData['access_expires_at']);
        $this->assertMatchesRegularExpression('/Z$/', $newData['idle_expires_at']);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $oldMobileTokenId]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $webTokenId, 'client_type' => 'web']);
        $this->assertDatabaseHas('personal_access_tokens', [
            'mobile_session_id' => $otherSessionId,
            'client_type' => 'android',
        ]);
        $this->assertDatabaseHas('personal_access_tokens', [
            'mobile_session_id' => MobileSession::firstOrFail()->id,
            'client_type' => 'android',
        ]);
    }

    public function test_reusing_rotated_refresh_token_revokes_the_session(): void
    {
        $oldRefresh = $this->login()['refresh_token'];
        $this->postJson('/api/mobile/token/refresh', ['refresh_token' => $oldRefresh])->assertOk();

        $this->postJson('/api/mobile/token/refresh', ['refresh_token' => $oldRefresh])
            ->assertUnauthorized()
            ->assertJson(['code' => ResponseCode::USER_UNAUTHORIZED]);

        $this->assertNotNull(MobileSession::firstOrFail()->revoked_at);
        $this->assertDatabaseMissing('personal_access_tokens', ['client_type' => 'android']);
    }

    public function test_expired_session_is_revoked_on_refresh(): void
    {
        $refreshToken = $this->login()['refresh_token'];
        MobileSession::firstOrFail()->update(['idle_expires_at' => now()->subSecond()]);

        $this->postJson('/api/mobile/token/refresh', ['refresh_token' => $refreshToken])
            ->assertUnauthorized();

        $this->assertNotNull(MobileSession::firstOrFail()->revoked_at);
    }

    public function test_active_session_has_no_absolute_expiry_and_idle_expiry_slides_on_refresh(): void
    {
        $startedAt = CarbonImmutable::parse('2026-07-18 10:00:00');
        CarbonImmutable::setTestNow($startedAt);
        $refreshToken = $this->login()['refresh_token'];

        foreach (range(1, 7) as $cycle) {
            CarbonImmutable::setTestNow($startedAt->addDays(29 * $cycle));
            $data = $this->postJson('/api/mobile/token/refresh', ['refresh_token' => $refreshToken])
                ->assertOk()
                ->assertJson(['code' => ResponseCode::SUCCESS])
                ->json('data');
            $this->assertNotSame($refreshToken, $data['refresh_token']);
            $refreshToken = $data['refresh_token'];
        }

        $session = MobileSession::firstOrFail();
        $this->assertNull($session->revoked_at);
        $this->assertTrue($session->idle_expires_at->equalTo(CarbonImmutable::now()->addDays(30)));
        $this->assertArrayNotHasKey('absolute_expires_at', $data);
    }

    public function test_logout_is_idempotent_and_does_not_revoke_other_tokens(): void
    {
        $refreshToken = $this->login()['refresh_token'];
        $webTokenId = $this->user->createToken('web')->accessToken->id;
        $otherSessionData = $this->login(['installation_id' => 'other-install']);
        $otherSessionId = explode('.', $otherSessionData['refresh_token'], 2)[0];

        $this->postJson('/api/mobile/logout', ['refresh_token' => $refreshToken])->assertOk();
        $this->postJson('/api/mobile/logout', ['refresh_token' => $refreshToken])->assertOk();

        $this->assertDatabaseHas('personal_access_tokens', ['id' => $webTokenId]);
        $this->assertDatabaseHas('personal_access_tokens', ['mobile_session_id' => $otherSessionId]);
        $this->assertDatabaseHas('mobile_sessions', ['id' => $otherSessionId, 'revoked_at' => null]);
    }

    public function test_version_returns_configured_public_release_metadata(): void
    {
        config(['mobile.release' => [
            'version_name' => '1.2.3',
            'version_code' => 123,
            'notes' => '修复登录问题',
            'apk_url' => 'https://cpttmm.vip/android/cpttmm-1.2.3.apk',
            'backup_apk_url' => 'https://cpttmm.com/android/cpttmm-1.2.3.apk',
            'github_url' => 'https://github.com/example/releases/tag/android-v1.2.3',
            'sha256' => str_repeat('a', 64),
        ]]);

        $this->getJson('/api/mobile/version')
            ->assertOk()
            ->assertJson([
                'code' => ResponseCode::SUCCESS,
                'data' => [
                    'version_name' => '1.2.3',
                    'version_code' => 123,
                    'notes' => '修复登录问题',
                    'apk_url' => 'https://cpttmm.vip/android/cpttmm-1.2.3.apk',
                    'backup_apk_url' => 'https://cpttmm.com/android/cpttmm-1.2.3.apk',
                    'github_url' => 'https://github.com/example/releases/tag/android-v1.2.3',
                    'sha256' => str_repeat('a', 64),
                ],
            ]);
    }

    public function test_version_prefers_the_published_release_manifest(): void
    {
        $manifestPath = tempnam(sys_get_temp_dir(), 'android-release-');
        file_put_contents($manifestPath, json_encode([
            'version_name' => '2.0.1',
            'version_code' => 2000001,
            'notes' => '自动生成的发布说明',
            'apk_url' => 'https://cpttmm.vip/android/cpttmm-2.0.1.apk',
            'backup_apk_url' => 'https://cpttmm.com/android/cpttmm-2.0.1.apk',
            'github_url' => 'https://github.com/example/release',
            'sha256' => str_repeat('b', 64),
            'unexpected' => 'must not leak',
        ], JSON_THROW_ON_ERROR));
        config(['mobile.release_manifest_path' => $manifestPath]);

        try {
            $this->getJson('/api/mobile/version')
                ->assertOk()
                ->assertJsonPath('data.version_name', '2.0.1')
                ->assertJsonPath('data.version_code', 2000001)
                ->assertJsonPath('data.notes', '自动生成的发布说明')
                ->assertJsonPath('data.apk_url', 'https://cpttmm.vip/android/cpttmm-2.0.1.apk')
                ->assertJsonPath('data.backup_apk_url', 'https://cpttmm.com/android/cpttmm-2.0.1.apk')
                ->assertJsonMissingPath('data.unexpected');
        } finally {
            unlink($manifestPath);
        }
    }

    public function test_existing_web_custom_account_endpoint_uses_shared_service(): void
    {
        Bus::fake();
        $this->user->forceFill(['coin' => 200000])->save();
        $webToken = $this->user->createToken('web')->plainTextToken;

        $this->browser($this->user)
            ->postJson('/api/user/create_custom', [
                'binggan' => $this->user->binggan,
                'binggan_apply' => 'CustomCookie',
                'password' => 'password_123',
                'transfer_binggan' => false,
            ])
            ->assertOk()
            ->assertJson([
                'code' => ResponseCode::SUCCESS,
                'data' => ['binggan' => 'CustomCookie'],
            ]);
    }

    public function test_mobile_custom_account_endpoint_is_not_available(): void
    {
        $this->postJson('/api/mobile/custom-account')->assertStatus(405);
    }

    public function test_android_password_change_revokes_every_login(): void
    {
        $current = $this->login();
        $other = $this->login();
        $this->user->createToken('web');
        $this->withToken($current['access_token'])->postJson('/api/set_password', ['new_password' => 'new_password'])
            ->assertJsonPath('code', 200)->assertJsonMissingPath('data.refresh_token');
        $this->assertDatabaseCount('personal_access_tokens', 0);
        foreach ([$current, $other] as $old) {
            $this->app['auth']->forgetGuards();
            $this->withToken($old['access_token'])->postJson('/api/user/show')->assertUnauthorized();
            $this->postJson('/api/mobile/token/refresh', ['refresh_token' => $old['refresh_token']])->assertUnauthorized();
        }
    }

    public function test_native_password_change_requires_matching_credentials_and_preserves_both_sessions_on_failure(): void
    {
        $current = $this->login();
        $other = $this->login();
        $this->withToken($current['access_token'])->postJson('/api/mobile/password', [
            'refresh_token' => $other['refresh_token'], 'new_password' => 'new_password',
        ])->assertUnauthorized();
        $this->assertNull($this->user->refresh()->password);
        $this->assertSame(0, $this->user->web_session_version);
        foreach ([$current, $other] as $session) {
            $this->postJson('/api/mobile/token/refresh', ['refresh_token' => $session['refresh_token']])->assertOk();
        }
    }

    public function test_permanent_ban_then_unban_does_not_restore_old_sessions(): void
    {
        $mobile = $this->login();
        $this->user->forceFill(['locked_count' => 3])->save();
        $this->user->createToken('web');
        app(\App\Services\UserLockService::class)->lock($this->user);
        $this->assertTrue($this->user->is_banned);
        $this->user->forceFill(['is_banned' => false])->save();
        $this->assertSame(1, $this->user->refresh()->web_session_version);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->postJson('/api/mobile/token/refresh', ['refresh_token' => $mobile['refresh_token']])->assertUnauthorized();
    }

    public function test_native_password_change_rotates_both_credentials(): void
    {
        $old = $this->login();
        $new = $this->withToken($old['access_token'])->postJson('/api/mobile/password', ['refresh_token' => $old['refresh_token'], 'new_password' => 'new_password'])
            ->assertOk()->assertJsonPath('code', 200)->json('data');
        $this->assertNotSame($old['access_token'], $new['access_token']);
        $this->postJson('/api/mobile/token/refresh', ['refresh_token' => $old['refresh_token']])->assertUnauthorized();
        $this->postJson('/api/mobile/token/refresh', ['refresh_token' => $new['refresh_token']])->assertOk();
    }

    public function test_web_password_change_revokes_every_old_login(): void
    {
        $this->login();
        $this->login();
        $this->user->forceFill(['locked_until' => now()->addDay()])->save();
        $old = $this->user->createToken('web');
        $other = $this->user->createToken('web');
        $this->browser($this->user)->postJson('/api/set_password', ['new_password' => 'new_password'])
            ->assertJsonPath('code', 200)->assertJsonMissingPath('data.token');
        $this->assertSame(2, MobileSession::whereNotNull('revoked_at')->count());
        foreach ([$old, $other] as $token) {
            $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->accessToken->id]);
        }
    }

    public function test_web_custom_account_transfer_revokes_mobile_sessions(): void
    {
        Bus::fake();
        $this->user->forceFill(['coin' => 200000])->save();
        $this->login();
        $webToken = $this->user->createToken('web')->plainTextToken;

        $this->browser($this->user)
            ->postJson('/api/user/create_custom', [
                'binggan' => $this->user->binggan,
                'binggan_apply' => 'CustomCookie',
                'password' => 'password_123',
                'transfer_binggan' => true,
            ])
            ->assertOk()
            ->assertJson(['code' => ResponseCode::SUCCESS]);

        $this->assertTrue($this->user->fresh()->is_banned);
        $this->assertNotNull(MobileSession::firstOrFail()->revoked_at);
        $this->assertDatabaseMissing('personal_access_tokens', ['client_type' => 'android']);
    }

    public function test_logout_all_is_account_scoped(): void
    {
        $mobile = $this->login();
        $other = User::factory()->create()->createToken('web');
        $this->user->createToken('web');
        $this->withToken($mobile['access_token'])->postJson('/api/logout-all')->assertJsonPath('code', 200);
        $this->assertSame(0, $this->user->tokens()->count());
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $other->accessToken->id]);
        $this->postJson('/api/mobile/token/refresh', ['refresh_token' => $mobile['refresh_token']])->assertUnauthorized();
    }

    public function test_prune_grace_period_does_not_affect_active_mobile_session(): void
    {
        $this->login();
        $recent = $this->user->createToken('web', ['normal'], now()->subHour());
        $old = $this->user->createToken('web', ['normal'], now()->subHours(25));
        $this->withToken($recent->plainTextToken)->postJson('/api/user/show')->assertUnauthorized();
        $this->artisan('sanctum:prune-expired --hours=24')->assertSuccessful();
        $this->assertNull($old->accessToken->fresh());
        $this->assertNotNull($recent->accessToken->fresh());
        $this->assertDatabaseHas('mobile_sessions', ['user_id' => $this->user->id, 'revoked_at' => null]);
    }

    private function login(array $overrides = []): array
    {
        return $this->postJson('/api/mobile/login', $this->loginPayload($overrides))
            ->assertOk()
            ->assertJson(['code' => ResponseCode::SUCCESS])
            ->json('data');
    }

    private function loginPayload(array $overrides = []): array
    {
        return array_merge([
            'binggan' => $this->user->binggan,
            'installation_id' => 'install-123', 'password' => 'secret',
            'device_name' => 'Pixel Test',
            'app_version' => '0.1.0',
        ], $overrides);
    }
}
