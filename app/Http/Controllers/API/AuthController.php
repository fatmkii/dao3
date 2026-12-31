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

            ProcessUserActive::afterAuthentication(
                [
                    'binggan' => $user->binggan,
                    'user_id' => $user->id,
                    'active' => '用户导入了饼干',
                    'content' => $request->ip(),
                ]
            );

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
            $candidate = PersonalAccessToken::findToken($input['legacy_token']);
            $token = $user && $candidate ? $user->tokens()->whereKey($candidate->id)->lockForUpdate()->first() : null;
            if (! $user || $user->binggan !== $input['binggan'] || ! $user->loginAllowed()
                || ! $token || $token->client_type !== 'web' || $token->mobile_session_id
                || ! hash_equals($token->token, $candidate->token)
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
        DB::transaction(function () use ($request) {
            [$user] = $this->sessions->lockAuthenticatedUser($request);
            $this->sessions->revokeAllForUser($user, 'logout-all');
        });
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
            [$user, $previous] = $this->sessions->lockAuthenticatedUser($request);
            $native = $request->routeIs('mobile.password');
            if ($native) {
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
            if (! $previous) {
                DB::afterCommit(fn () => WebSession::login($request, $user, true));
            }
            ProcessUserActive::afterAuthentication(['binggan' => $user->binggan, 'user_id' => $user->id, 'active' => '用户更新了密码', 'content' => '密码已更新']);

            return response()->json(['code' => ResponseCode::SUCCESS, 'message' => '密码已更新，其他登录已撤销', 'data' => $data]);
        });
    }
}
