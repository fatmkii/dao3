<?php

namespace Tests\Feature;

use App\Common\ResponseCode;
use App\Jobs\ProcessUserCreatedLocation;
use App\Models\RegistrationInvite;
use App\Models\User;
use App\Services\RegistrationInviteService;
use App\Services\UserRegistrationService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class RegistrationInviteTest extends TestCase
{
    use RefreshDatabase;

    private const IP = '192.0.2.73';

    private array $redisKeys = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-02 12:00:00'));
        Bus::fake([ProcessUserCreatedLocation::class]);
    }

    protected function tearDown(): void
    {
        foreach ($this->redisKeys as $key) {
            Redis::del($key);
        }

        parent::tearDown();
    }

    public function test_generation_requires_current_super_admin_permission(): void
    {
        $this->postJson('/api/admin/invites')->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create(['admin' => 20]), ['super_admin']);
        $this->postJson('/api/admin/invites', ['confirm_duplicate' => true])
            ->assertForbidden()->assertJsonPath('code', ResponseCode::ADMIN_UNAUTHORIZED);

        Sanctum::actingAs(User::factory()->admin()->create(), ['admin']);
        $this->postJson('/api/admin/invites')->assertForbidden();

        $this->assertDatabaseCount('registration_invites', 0);
    }

    public function test_super_admin_can_generate_week_long_invite_with_no_email_while_registration_is_paused(): void
    {
        $this->setRegistrationEnabled(false);
        $this->signInSuperAdmin();

        $data = $this->postJson('/api/admin/invites')
            ->assertOk()->assertJsonPath('code', ResponseCode::SUCCESS)->json('data');

        $this->assertMatchesRegularExpression('/\A[a-f0-9]{32}\z/', $data['invite_code']);
        $this->assertTrue(now()->addWeek()->equalTo(Carbon::parse($data['expires_at'])));
        $this->assertDatabaseHas('registration_invites', [
            'invite_code' => $data['invite_code'],
            'email' => null,
            'is_used' => false,
            'user_id' => null,
            'binggan' => null,
            'used_at' => null,
            'expires_at' => now()->addWeek(),
        ]);
        $this->postJson('/api/admin/invites', ['email' => 'invalid email'])->assertUnprocessable();
        $this->assertDatabaseCount('registration_invites', 1);
    }

    public function test_duplicate_email_confirms_active_and_redeemed_invites_and_ignores_expired_unused_invites(): void
    {
        $this->signInSuperAdmin();
        $email = 'member@example.com';
        $this->createInvite(['email' => $email, 'expires_at' => now()]);

        $firstCode = $this->postJson('/api/admin/invites', ['email' => ' Member@EXAMPLE.COM '])
            ->assertOk()->assertJsonMissingPath('data.requires_confirmation')->json('data.invite_code');
        $this->assertDatabaseHas('registration_invites', ['email' => $email, 'invite_code' => $firstCode]);

        $this->postJson('/api/admin/invites', ['email' => $email])
            ->assertOk()->assertJsonPath('data', [
                'requires_confirmation' => true,
                'redeemed_count' => 0,
                'active_unused_count' => 1,
            ]);
        $this->assertDatabaseCount('registration_invites', 2);

        $this->createInvite([
            'email' => $email,
            'expires_at' => now()->subDay(),
            'is_used' => true,
            'used_at' => now()->subDays(2),
            'binggan' => 'prior0001',
            'user_id' => 123456,
        ]);

        $this->postJson('/api/admin/invites', ['email' => $email])
            ->assertOk()->assertJsonPath('data', [
                'requires_confirmation' => true,
                'redeemed_count' => 1,
                'active_unused_count' => 1,
            ]);
        $this->assertDatabaseCount('registration_invites', 3);

        $newCode = $this->postJson('/api/admin/invites', ['email' => $email, 'confirm_duplicate' => true])
            ->assertOk()->assertJsonMissingPath('data.requires_confirmation')->json('data.invite_code');
        $this->assertNotSame($firstCode, $newCode);
        $this->assertDatabaseHas('registration_invites', ['invite_code' => $firstCode, 'is_used' => false]);
        $this->assertDatabaseHas('registration_invites', ['invite_code' => $newCode, 'email' => $email]);
    }

    public static function sessionWriteFailures(): array
    {
        return [['insert into'], ['delete from']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('sessionWriteFailures')]
    public function test_consumed_invite_still_delivers_credential_if_session_rotation_fails(string $operation): void
    {
        config(['session.driver' => 'database']);
        $this->app->forgetInstance('session.store');
        $invite = $this->createInvite();
        $this->browser();
        DB::connection()->beforeExecuting(function ($sql) use ($operation) {
            if (str_starts_with($sql, $operation.' `sessions`')) {
                throw new RuntimeException('Session unavailable');
            }
        });

        $data = $this->postJson('/api/invite/redeem', ['invite_code' => $invite->invite_code])
            ->assertOk()->assertJsonPath('data.manual_login', true)
            ->assertCookieMissing(config('session.cookie'))->json('data');

        $this->redisKeys[] = 'new_user_'.$data['binggan'];
        $this->assertSame($invite->fresh()->binggan, $data['binggan']);
        $this->assertTrue($invite->fresh()->is_used);
        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_redeems_on_a_closed_calendar_day_and_preserves_ordinary_ip_and_fingerprint_records(): void
    {
        $this->assertFalse(app(UserRegistrationService::class)->isOpen());
        $cooldownKey = 'reg_record_'.self::IP;
        Redis::setex($cooldownKey, 3600, 'existing');
        $this->redisKeys[] = $cooldownKey;
        $fingerprint = ['created_UUID' => 'banned-device-01', 'count' => 5, 'is_banned' => true];
        DB::table('user_register')->insert($fingerprint);
        $first = $this->createInvite();
        $second = $this->createInvite();

        $firstUser = $this->redeem($first, self::IP);
        $secondUser = $this->redeem($second, self::IP);

        $this->assertNotSame($firstUser->id, $secondUser->id);
        $this->assertSame('existing', Redis::get($cooldownKey));
        $this->assertLessThanOrEqual(3600, Redis::ttl($cooldownKey));
        $this->assertDatabaseCount('user_register', 1);
        $this->assertDatabaseHas('user_register', $fingerprint);
        Bus::assertDispatchedTimes(ProcessUserCreatedLocation::class, 2);

        $this->browser()->postJson('/api/invite/redeem', ['invite_code' => $first->invite_code])
            ->assertOk()->assertJsonPath('code', ResponseCode::USER_REGISTER_FAIL);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_pause_keeps_the_code_unused_and_success_does_not_start_an_ip_cooldown(): void
    {
        $invite = $this->createInvite();
        $this->setRegistrationEnabled(false);

        $this->browser()->postJson('/api/invite/redeem', ['invite_code' => $invite->invite_code])
            ->assertOk()->assertJsonPath('code', ResponseCode::USER_NEW_CLOSED);
        $this->assertFalse($invite->fresh()->is_used);
        $this->assertDatabaseCount('users', 0);

        $this->setRegistrationEnabled(true);
        $ip = '192.0.2.74';
        $this->redisKeys[] = 'reg_record_'.$ip;
        $this->redeem($invite, $ip);
        $this->assertSame(0, (int) Redis::exists('reg_record_'.$ip));
    }

    public function test_rejects_bad_codes_and_a_code_at_its_expiration_time(): void
    {
        $invite = $this->createInvite(['expires_at' => now()]);

        $this->browser()->postJson('/api/invite/redeem')->assertUnprocessable();
        $this->browser()->postJson('/api/invite/redeem', ['invite_code' => 'invalid'])->assertUnprocessable();
        foreach ([str_repeat('0', 32), $invite->invite_code] as $code) {
            $this->browser()->postJson('/api/invite/redeem', ['invite_code' => $code])
                ->assertOk()->assertJsonPath('code', ResponseCode::USER_REGISTER_FAIL);
        }

        $this->assertFalse($invite->fresh()->is_used);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_redemption_accepts_the_code_only_from_the_request_body(): void
    {
        $invite = $this->createInvite();

        $this->browser()->postJson('/api/invite/redeem?invite_code='.$invite->invite_code)->assertUnprocessable();

        $this->assertFalse($invite->fresh()->is_used);
    }

    public function test_signed_in_user_cannot_consume_an_invite(): void
    {
        $token = User::factory()->create();
        $invite = $this->createInvite();

        $this->browser($token)->postJson('/api/invite/redeem', ['invite_code' => $invite->invite_code])
            ->assertOk()->assertJsonPath('code', ResponseCode::USER_CANNOT);

        $this->assertFalse($invite->fresh()->is_used);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_failure_to_mark_the_new_user_rolls_back_the_claim_and_token(): void
    {
        $invite = $this->createInvite();
        $this->partialMock(UserRegistrationService::class)->shouldReceive('markNewUser')->once()->andReturn(false);

        $this->browser()->postJson('/api/invite/redeem', ['invite_code' => $invite->invite_code])
            ->assertOk()->assertJsonPath('code', ResponseCode::DEFAULT);

        $this->assertFalse($invite->fresh()->is_used);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        Bus::assertNotDispatched(ProcessUserCreatedLocation::class);
    }

    public function test_invite_storage_errors_omit_sensitive_bindings(): void
    {
        $code = str_repeat('a', 32);
        $this->mock(RegistrationInviteService::class)->shouldReceive('redeem')->once()->andThrow(
            new QueryException('mysql', 'SELECT * FROM registration_invites WHERE invite_code = ?', [$code], new RuntimeException),
        );
        Log::spy();

        $this->browser()->postJson('/api/invite/redeem', ['invite_code' => $code])
            ->assertStatus(500)->assertExactJson([
                'code' => ResponseCode::DATABASE_FAILED,
                'message' => '暂时无法处理邀请码，请稍后再试。',
            ]);

        Log::shouldHaveReceived('error')->once()->with('Invitation registration storage error', [
            'route' => 'invite.redeem', 'exception_class' => QueryException::class, 'sql_state' => null,
        ]);
    }

    private function signInSuperAdmin(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create(), ['super_admin']);
    }

    private function setRegistrationEnabled(bool $enabled): void
    {
        DB::table('global_setting')->where('key', 'new_binggan')->update(['value' => json_encode($enabled)]);
    }

    private function createInvite(array $attributes = []): RegistrationInvite
    {
        $invite = new RegistrationInvite;
        $invite->forceFill($attributes + [
            'invite_code' => bin2hex(random_bytes(16)),
            'expires_at' => now()->addWeek(),
        ])->save();

        return $invite;
    }

    private function redeem(RegistrationInvite $invite, string $ip): User
    {
        $data = $this->browser()->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/invite/redeem', ['invite_code' => ' '.$invite->invite_code.' '])
            ->assertOk()->assertJsonPath('code', ResponseCode::SUCCESS)->json('data');
        $binggan = $data['binggan'];
        $this->redisKeys[] = 'new_user_'.$binggan;
        $user = User::where('binggan', $binggan)->firstOrFail();
        $this->assertArrayNotHasKey('token', $data);
        $this->assertAuthenticatedAs($user, 'web');

        $this->assertSame($ip, $user->created_ip);
        $this->assertNull($user->created_UUID);
        $this->assertSame(300, $user->coin);
        $this->assertGreaterThan(86390, Redis::ttl('new_user_'.$binggan));
        $this->assertDatabaseHas('registration_invites', [
            'id' => $invite->id,
            'is_used' => true,
            'binggan' => $binggan,
            'user_id' => $user->id,
            'used_at' => now(),
        ]);

        return $user;
    }
}
