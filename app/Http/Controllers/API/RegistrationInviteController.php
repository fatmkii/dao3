<?php

namespace App\Http\Controllers\API;

use App\Common\ResponseCode;
use App\Exceptions\RegistrationException;
use App\Http\Controllers\Controller;
use App\Services\RegistrationInviteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class RegistrationInviteController extends Controller
{
    public function __construct(private readonly RegistrationInviteService $invites)
    {
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        if ((int) $user->admin < 99 || ! $user->allowsAdmin('super_admin')) {
            return response()->json([
                'code' => ResponseCode::ADMIN_UNAUTHORIZED,
                'message' => ResponseCode::$codeMap[ResponseCode::ADMIN_UNAUTHORIZED],
            ], 403);
        }

        $validated = Validator::validate($request->post(), [
            'email' => 'nullable|string|email|max:254',
            'confirm_duplicate' => 'sometimes|boolean',
        ], ['email.email' => '请输入有效的邮箱地址。']);
        $data = $this->invites->generate($validated['email'] ?? null, (bool) ($validated['confirm_duplicate'] ?? false));

        return response()->json([
            'code' => ResponseCode::SUCCESS,
            'message' => isset($data['requires_confirmation']) ? '请确认是否继续生成邀请码。' : '邀请码已生成。',
            'data' => $data,
        ])->header('Cache-Control', 'no-store');
    }

    public function redeem(Request $request): JsonResponse
    {
        if ($request->user('sanctum') !== null) {
            return response()->json([
                'code' => ResponseCode::USER_CANNOT,
                'message' => '请先退出当前饼干，再领取新饼干。',
            ]);
        }

        $validated = Validator::validate($request->post(), [
            'invite_code' => ['required', 'string', 'regex:/\A[a-f0-9]{32}\z/'],
        ], [
            'invite_code.required' => '请输入邀请码。',
            'invite_code.regex' => '邀请码格式不正确。',
        ]);

        try {
            $user = $this->invites->redeem($validated['invite_code'], $request->ip());
            $request->attributes->set('new_binggan', $user->binggan);
            \App\Services\WebSession::login($request, $user);
            $data = ['binggan' => $user->binggan];
        } catch (RegistrationException $exception) {
            return response()->json([
                'code' => $exception->responseCode,
                'message' => $exception->getMessage(),
            ]);
        }

        return response()->json([
            'code' => ResponseCode::SUCCESS,
            'message' => '领取饼干成功！建议在个人中心设置密码哦。（新饼干24小时内暂时不能发帖）',
            'data' => $data,
        ])->header('Cache-Control', 'no-store');
    }
}
