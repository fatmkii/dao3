<?php

namespace Tests\Feature;

use App\Common\ResponseCode;
use App\Exceptions\RegistrationException;
use App\Jobs\ProcessUserCreatedLocation;
use App\Models\RegistrationInvite;
use App\Models\User;
use App\Services\RegistrationInviteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;
use Throwable;

class RegistrationInviteConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_one_concurrent_claim_creates_a_user_without_a_token(): void
    {
        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('pcntl is required for the concurrency check');
        }

        Bus::fake([ProcessUserCreatedLocation::class]);
        $invite = RegistrationInvite::create([
            'invite_code' => bin2hex(random_bytes(16)),
            'expires_at' => now()->addWeek(),
        ]);
        // Give both workers time to reach the same invite while the first is being redeemed.
        RegistrationInvite::updating(static fn () => usleep(150_000));
        DB::commit();
        DB::disconnect();

        $ips = ['192.0.2.75', '192.0.2.76'];
        $startAt = microtime(true) + 0.3;
        $children = [];
        foreach ($ips as $ip) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                while (microtime(true) < $startAt) {
                    usleep(1_000);
                }

                try {
                    app(RegistrationInviteService::class)->redeem($invite->invite_code, $ip);
                    exit(0);
                } catch (RegistrationException $exception) {
                    exit($exception->responseCode === ResponseCode::USER_REGISTER_FAIL ? 2 : 3);
                } catch (Throwable $exception) {
                    fwrite(STDERR, $exception::class.PHP_EOL);
                    exit(4);
                }
            }

            $this->assertGreaterThan(0, $pid);
            $children[] = $pid;
        }

        $exitCodes = [];
        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
            $exitCodes[] = pcntl_wifexited($status) ? pcntl_wexitstatus($status) : -1;
        }
        sort($exitCodes);

        try {
            $this->assertSame([0, 2], $exitCodes);
            $this->assertDatabaseCount('users', 1);
            $this->assertDatabaseCount('personal_access_tokens', 0);
            $user = User::firstOrFail();
            $this->assertDatabaseHas('registration_invites', [
                'id' => $invite->id,
                'is_used' => true,
                'user_id' => $user->id,
                'binggan' => $user->binggan,
            ]);
        } finally {
            foreach (User::whereIn('created_ip', $ips)->get() as $user) {
                Redis::del('new_user_'.$user->binggan);
                $user->tokens()->delete();
                $user->delete();
            }
            $invite->delete();
        }
    }
}
