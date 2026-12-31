<?php

namespace App\Services;

use App\Common\NewBingganChecker;
use App\Common\ResponseCode;
use App\Exceptions\RegistrationException;
use App\Facades\GlobalSetting;
use App\Jobs\ProcessUserCreatedLocation;
use App\Models\User;
use Illuminate\Support\Facades\Redis;

class UserRegistrationService
{
    private const IP_COOLDOWN_SECONDS = 7 * 24 * 3600;

    private const IP_COOLDOWN_RESERVATION_SECONDS = 300;

    private const NEW_USER_SECONDS = 24 * 3600;

    private const BINGGAN_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnprstuvwxyz1234567890';

    public function isOpen(): bool
    {
        [$isOpen] = NewBingganChecker::check();

        return $this->isEnabled() && $isOpen;
    }

    public function isEnabled(): bool
    {
        return (bool) GlobalSetting::get('new_binggan');
    }

    public function ipCooldownDays(string $ip): ?int
    {
        $key = 'reg_record_'.$ip;
        if (! Redis::exists($key)) {
            return null;
        }

        return intval(Redis::ttl($key) / 86400) + 1;
    }

    public function reserveIpCooldown(string $ip): ?string
    {
        $reservation = bin2hex(random_bytes(16));
        $reserved = Redis::set(
            'reg_record_'.$ip,
            $reservation,
            'EX',
            self::IP_COOLDOWN_RESERVATION_SECONDS,
            'NX',
        );

        return $reserved ? $reservation : null;
    }

    public function cancelIpCooldownReservation(string $ip, string $reservation): void
    {
        Redis::eval(
            <<<'LUA'
if redis.call('get', KEYS[1]) == ARGV[1] then
    return redis.call('del', KEYS[1])
end
return 0
LUA,
            1,
            'reg_record_'.$ip,
            $reservation,
        );
    }

    public function createUser(string $ip, ?string $registrationReference = null): User
    {
        do {
            $binggan = $this->randomBinggan(9);
        } while (User::where('binggan', $binggan)->exists());

        $user = new User;
        $user->binggan = $binggan;
        $user->created_ip = $ip;
        $user->created_UUID = $registrationReference;
        $user->coin = 300;
        $user->save();
        if (! $this->markNewUser($user)) {
            throw new RegistrationException(ResponseCode::DEFAULT, '暂时无法领取饼干，请稍后再试。');
        }

        return $user;
    }

    public function complete(User $user, string $ip): void
    {
        // The account already exists. Keep the reservation if extending its TTL fails.
        rescue(fn () => Redis::setex('reg_record_'.$ip, self::IP_COOLDOWN_SECONDS, 1));
        rescue(fn () => $this->queueCreatedLocationLookup($user, $ip));
    }

    public function markNewUser(User $user): bool
    {
        return (bool) Redis::setex('new_user_'.$user->binggan, self::NEW_USER_SECONDS, 1);
    }

    public function queueCreatedLocationLookup(User $user, string $ip): void
    {
        ProcessUserCreatedLocation::dispatch([
            'IP' => $ip,
            'user_id' => $user->id,
        ]);
    }

    private function randomBinggan(int $length): string
    {
        $output = '';
        $lastIndex = strlen(self::BINGGAN_ALPHABET) - 1;
        for ($index = 0; $index < $length; $index++) {
            $output .= self::BINGGAN_ALPHABET[random_int(0, $lastIndex)];
        }

        return $output;
    }
}
