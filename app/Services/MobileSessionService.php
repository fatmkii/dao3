<?php

namespace App\Services;

use App\Exceptions\MobileSessionException;
use App\Models\MobileSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\TransientToken;

class MobileSessionService
{
    private const ACCESS_TOKEN_MINUTES = 60;

    private const IDLE_DAYS = 30;

    public function create(User $user, string $installationId, string $deviceName, string $appVersion): array
    {
        return DB::transaction(function () use ($user, $installationId, $deviceName, $appVersion) {
            $now = CarbonImmutable::now();
            $secret = $this->newRefreshSecret();
            $session = MobileSession::create([
                'user_id' => $user->id,
                'installation_id_hash' => hash('sha256', $installationId),
                'refresh_token_hash' => hash('sha256', $secret),
                'device_name' => $deviceName,
                'app_version' => $appVersion,
                'last_used_at' => $now,
                'idle_expires_at' => $now->addDays(self::IDLE_DAYS),
            ]);

            return $this->sessionPayload($session, $secret);
        });
    }

    public function refresh(string $refreshToken): array
    {
        [$sessionId, $secret] = $this->parseRefreshToken($refreshToken);
        $result = DB::transaction(function () use ($sessionId, $secret) {
            $owner = MobileSession::whereKey($sessionId)->value('user_id');
            $user = User::lockForUpdate()->find($owner);
            $session = MobileSession::query()->lockForUpdate()->find($sessionId);
            if (! $session || $session->revoked_at) {
                return null;
            }

            if (! hash_equals($session->refresh_token_hash, hash('sha256', $secret))) {
                $this->revoke($session);

                return null;
            }

            $now = CarbonImmutable::now();
            if (! $user?->loginAllowed() || $session->idle_expires_at->lte($now)) {
                $this->revoke($session);

                return null;
            }

            $newSecret = $this->newRefreshSecret();
            $session->forceFill([
                'refresh_token_hash' => hash('sha256', $newSecret),
                'last_used_at' => $now,
                'idle_expires_at' => $now->addDays(self::IDLE_DAYS),
            ])->save();
            $this->deleteAccessTokens($session);

            return $this->sessionPayload($session->setRelation('user', $user), $newSecret);
        });

        if (! $result) {
            throw new MobileSessionException('移动会话已失效，请重新登录');
        }

        return $result;
    }

    public function logout(string $refreshToken): void
    {
        [$sessionId, $secret] = $this->parseRefreshToken($refreshToken);
        DB::transaction(function () use ($sessionId, $secret) {
            $owner = MobileSession::whereKey($sessionId)->value('user_id');
            $user = User::lockForUpdate()->find($owner);
            $session = MobileSession::query()->lockForUpdate()->find($sessionId);
            if (! $user || ! $session || $session->revoked_at) {
                return;
            }

            if (hash_equals($session->refresh_token_hash, hash('sha256', $secret))) {
                $this->revoke($session);
            }
        });
    }

    // Called inside the transaction for password changes, transfers and global logout.
    /** @return array{User, ?MobileSession} */
    public function lockAuthenticatedUser(Request $request): array
    {
        $actor = $request->user();
        $user = User::lockForUpdate()->findOrFail($actor->id);
        abort_unless($user->loginAllowed(), 401);
        $token = $actor->currentAccessToken();
        if ($token instanceof TransientToken) {
            abort_unless($request->hasSession() && WebSession::valid($request, $user), 401);
            $handler = $request->session()->getHandler();
            if ($handler instanceof WebSessionHandler) {
                abort_unless($handler->lockActive($request->session()->getId()), 401);
            }
        } else {
            abort_unless($token instanceof PersonalAccessToken && $token->client_type === 'android', 401);
            $session = $user->mobileSessions()->whereKey($token->mobile_session_id)->lockForUpdate()->first();
            $access = $user->tokens()->whereKey($token->id)->where('client_type', 'android')
                ->where('mobile_session_id', $token->mobile_session_id)->lockForUpdate()->first();
            abort_unless($session && ! $session->revoked_at && $session->idle_expires_at->isFuture()
                && $access?->expires_at?->isFuture() && hash_equals($access->token, $token->token), 401);
        }

        return [$user, $session ?? null];
    }

    public function revokeAllForUser(User $user, string $reason = 'ban', ?int $operatorId = null): void
    {
        $audit = ['result' => 'success', 'user_id' => $user->id, 'operator_id' => $operatorId ?? auth()->id(), 'reason' => $reason];
        DB::transaction(function () use ($user, $audit) {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            $locked->increment('web_session_version');
            $user->web_session_version = $locked->web_session_version;
            $user->syncOriginalAttribute('web_session_version');
            $user->mobileSessions()->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $user->tokens()->whereIn('client_type', ['web', 'android'])->delete();
            DB::afterCommit(fn () => rescue(fn () => \Illuminate\Support\Facades\Log::info('Account sessions revoked', $audit), report: false));
        });
    }

    public function replacement(MobileSession $previous): array
    {
        $session = $previous->replicate(['revoked_at', 'refresh_token_hash']);
        $secret = $this->newRefreshSecret();
        $session->forceFill([
            'refresh_token_hash' => hash('sha256', $secret),
            'last_used_at' => now(),
            'idle_expires_at' => now()->addDays(self::IDLE_DAYS),
        ])->save();

        return $this->sessionPayload($session, $secret);
    }

    private function sessionPayload(MobileSession $session, string $refreshSecret): array
    {
        $accessExpiresAt = CarbonImmutable::now()->addMinutes(self::ACCESS_TOKEN_MINUTES);
        $newToken = $session->user->createToken('android', $session->user->tokenAbilities(), $accessExpiresAt);
        $newToken->accessToken->forceFill([
            'mobile_session_id' => $session->id,
            'client_type' => 'android',
        ])->save();

        return [
            'binggan' => $session->user->binggan,
            'access_token' => $newToken->plainTextToken,
            'access_expires_at' => $accessExpiresAt->utc()->toIso8601ZuluString(),
            'refresh_token' => $session->id.'.'.$refreshSecret,
            'idle_expires_at' => $session->idle_expires_at->utc()->toIso8601ZuluString(),
        ];
    }

    private function revoke(MobileSession $session): void
    {
        $session->forceFill(['revoked_at' => now()])->save();
        $this->deleteAccessTokens($session);
    }

    private function deleteAccessTokens(MobileSession $session): void
    {
        $session->accessTokens()->where('client_type', 'android')
            ->where('tokenable_type', (new User)->getMorphClass())
            ->where('tokenable_id', $session->user_id)->delete();
    }

    private function parseRefreshToken(string $refreshToken): array
    {
        $parts = explode('.', $refreshToken, 2);
        if (count($parts) !== 2 || ! Str::isUuid($parts[0]) || strlen($parts[1]) < 40) {
            throw new MobileSessionException('移动会话凭据无效');
        }

        return $parts;
    }

    private function newRefreshSecret(): string
    {
        return Str::random(64);
    }
}
