<?php

namespace App\Services;

use App\Common\ResponseCode;
use App\Exceptions\RegistrationException;
use App\Models\RegistrationInvite;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class RegistrationInviteService
{
    public function __construct(private readonly UserRegistrationService $registration)
    {
    }

    public function generate(?string $email, bool $confirmDuplicate): array
    {
        $email = $email === null ? null : Str::lower($email);
        $now = now();

        if ($email !== null && ! $confirmDuplicate) {
            $counts = RegistrationInvite::query()
                ->where('email', $email)
                ->toBase()
                ->selectRaw('COUNT(CASE WHEN is_used = 1 THEN 1 END) AS redeemed_count')
                ->selectRaw('COUNT(CASE WHEN is_used = 0 AND expires_at > ? THEN 1 END) AS active_unused_count', [$now])
                ->first();

            if ($counts->redeemed_count || $counts->active_unused_count) {
                return [
                    'requires_confirmation' => true,
                    'redeemed_count' => (int) $counts->redeemed_count,
                    'active_unused_count' => (int) $counts->active_unused_count,
                ];
            }
        }

        $invite = RegistrationInvite::create([
            'invite_code' => bin2hex(random_bytes(16)),
            'email' => $email,
            'expires_at' => $now->addWeek(),
        ]);

        return [
            'invite_code' => $invite->invite_code,
            'expires_at' => $invite->expires_at->toIso8601String(),
        ];
    }

    public function redeem(string $inviteCode, string $ip): array
    {
        if (! $this->registration->isEnabled()) {
            throw new RegistrationException(
                ResponseCode::USER_NEW_CLOSED,
                ResponseCode::$codeMap[ResponseCode::USER_NEW_CLOSED],
            );
        }

        [$user, $token] = DB::transaction(function () use ($inviteCode, $ip) {
            $invite = RegistrationInvite::query()->where('invite_code', $inviteCode)->lockForUpdate()->first();
            $claimedAt = now();
            if ($invite === null || $invite->is_used || $invite->expires_at->lte($claimedAt)) {
                throw new RegistrationException(ResponseCode::USER_REGISTER_FAIL, '邀请码无效、已使用或已过期。');
            }

            $user = $this->registration->createUser($ip);
            $token = $user->createToken($user->binggan, ['normal'])->plainTextToken;
            $invite->is_used = true;
            $invite->user_id = $user->id;
            $invite->binggan = $user->binggan;
            $invite->used_at = $claimedAt;
            $invite->save();

            if (! $this->registration->markNewUser($user)) {
                throw new RegistrationException(ResponseCode::DEFAULT, '暂时无法领取饼干，请稍后再试。');
            }

            return [$user, $token];
        }, 3);

        DB::afterCommit(function () use ($user, $ip) {
            try {
                $this->registration->queueCreatedLocationLookup($user, $ip);
            } catch (Throwable $exception) {
                Log::warning('Could not queue invite registration location lookup', [
                    'user_id' => $user->id,
                    'exception_class' => $exception::class,
                ]);
            }
        });

        return ['binggan' => $user->binggan, 'token' => $token];
    }
}
