<?php

namespace App\Http\Controllers\API;

use App\Common\ResponseCode;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessUserActive;
use App\Models\User;
use App\Services\MobileSessionService;
use App\Services\WebSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function __construct(private readonly MobileSessionService $sessions)
    {
    }

    public function login(Request $request)
    {
        validator($request->post(), [
            'binggan' => 'required|string',
            'password' => 'nullable|string|alpha_dash',
        ])->validate();

        $binggan = $request->post('binggan');

        return DB::transaction(function () use ($request, $binggan) {
            $user = User::where('binggan', $binggan)->lockForUpdate()->first();
            if (! $user || $user->binggan !== $binggan) {
                return response()->json([
                    'code' => ResponseCode::USER_NOT_FOUND,
                    'message' => ResponseCode::$codeMap[ResponseCode::USER_NOT_FOUND],
                ]);
            }

            if (
                (! $user->is_banned && ! $user->loginAllowed()) || ! $user->passwordMatches($request->post('password'))
            ) {
                return response()->json([
                    'code' => ResponseCode::USER_PASSWORD_ERROR,
                    'message' => ResponseCode::$codeMap[ResponseCode::USER_PASSWORD_ERROR],
                ]);
            }

            if ($user->is_banned) {
                return response()->json(
                    [
                        'code' => ResponseCode::USER_BANNED,
                        'message' => ResponseCode::$codeMap[ResponseCode::USER_BANNED],
                    ],
                );
            }

            WebSession::login($request, $user);

            ProcessUserActive::dispatch(
                [
                    'binggan' => $user->binggan,
                    'user_id' => $user->id,
                    'active' => '用户导入了饼干',
                    'content' => $request->ip(),
                ]
            )->afterCommit();

            return response()->json(
                [
                    'code' => ResponseCode::SUCCESS,
                    'message' => '登录成功',
                    'data' => null,
                ],
            );
        });
    }

    public function status(Request $request)
    {
        $user = $request->hasSession() ? auth('web')->user() : null;

        return response()->json(['code' => ResponseCode::SUCCESS, 'data' => [
            'authenticated' => (bool) $user,
            'partition' => $user ? $request->session()->get('partition') : null,
            'migration_open' => WebSession::migrationOpen(),
        ]]);
    }

    public function migrate(Request $request)
    {
        abort_unless(WebSession::migrationOpen(), 410);
        $input = validator($request->post(), [
            'legacy_token' => 'required|string|max:512',
            'binggan' => 'required|string|max:255',
        ])->validate();

        return DB::transaction(function () use ($request, $input) {
            $user = User::where('binggan', $input['binggan'])->lockForUpdate()->first();
            $token = PersonalAccessToken::findToken($input['legacy_token']);
            if (! $user || $user->binggan !== $input['binggan'] || ! $user->loginAllowed()
                || ! $token || $token->client_type !== 'web' || $token->mobile_session_id
                || ! $user->tokens()->whereKey($token->id)->lockForUpdate()->exists()
                || ! $token->created_at?->gt(now()->subMinutes(43200))
                || ($token->expires_at && $token->expires_at->lte(now()))
                || ! collect($user->tokenAbilities())->every(fn ($ability) => $token->can($ability))) {
                return response()->json(['code' => ResponseCode::USER_UNAUTHORIZED, 'message' => '旧登录已失效，请重新导入'], 401);
            }
            abort_unless(WebSession::migrationOpen(), 410);
            WebSession::login($request, $user);

            return response()->json(['code' => ResponseCode::SUCCESS]);
        });
    }

    public function logout(Request $request)
    {
        WebSession::logout($request);

        return response()->json(['code' => ResponseCode::SUCCESS, 'message' => '已退出当前登录']);
    }

    public function logoutAll(Request $request)
    {
        $this->sessions->revokeAllForUser($request->user(), 'logout-all');
        if ($request->hasSession()) {
            WebSession::logout($request);
        }

        return response()->json(['code' => ResponseCode::SUCCESS, 'message' => '已退出全部设备']);
    }

    public function set_password(Request $request)
    {
        $input = validator($request->post(), [
            'old_password' => 'nullable|string|alpha_dash',
            'new_password' => 'required|string|alpha_dash|max:20|min:7',
            'refresh_token' => 'sometimes|string',
        ])->validate();

        return DB::transaction(function () use ($request, $input) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            $token = $request->user()->currentAccessToken();
            $web = $token instanceof \Laravel\Sanctum\TransientToken;
            abort_unless($user->loginAllowed() && ($web ? WebSession::valid($request, $user)
                : $token instanceof PersonalAccessToken && $user->tokens()->whereKey($token->id)->where('expires_at', '>', now())->lockForUpdate()->exists()), 401);
            $native = $request->is('api/mobile/password');
            if ($native) {
                $previous = $user->mobileSessions()->whereKey($token->mobile_session_id)->whereNull('revoked_at')->where('idle_expires_at', '>', now())->lockForUpdate()->first();
                [$id,$secret] = array_pad(explode('.', $input['refresh_token'] ?? '', 2), 2, '');
                abort_unless($previous && $id === $previous->id && hash_equals($previous->refresh_token_hash, hash('sha256', $secret)), 401);
            }
            if (! $user->passwordMatches($input['old_password'] ?? null)) {
                return response()->json(['code' => ResponseCode::USER_PASSWORD_ERROR, 'message' => ResponseCode::$codeMap[ResponseCode::USER_PASSWORD_ERROR]]);
            }

            $user->password = hash('sha256', $input['new_password'].config('app.password_salt'));
            $user->save();
            $this->sessions->revokeAllForUser($user, 'password');
            $data = $native ? $this->sessions->replacement($previous) : null;
            if ($web) {
                WebSession::login($request, $user, true);
            }
            ProcessUserActive::dispatch(['binggan' => $user->binggan, 'user_id' => $user->id, 'active' => '用户更新了密码', 'content' => '密码已更新'])->afterCommit();

            return response()->json(['code' => ResponseCode::SUCCESS, 'message' => '密码已更新，其他登录已撤销', 'data' => $data]);
        });
    }
}
