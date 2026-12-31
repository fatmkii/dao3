<?php

namespace App\Http\Middleware;

use App\Services\WebSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ValidateWebSession
{
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::guard('web')->user();
        if ($user && ! WebSession::valid($request, $user)) {
            WebSession::logout($request);
            if (! $request->isMethodSafe()) {
                abort(401);
            }
            $user = null;
        }
        if ($request->is('api/*')) {
            if ($user && $request->is('api/login', 'api/user/register', 'api/invite/redeem', 'api/session/migrate')) {
                return response()->json(['code' => \App\Common\ResponseCode::USER_CANNOT, 'message' => '请先退出当前登录']);
            }
            if ($user && (! $request->isMethodSafe() || $request->hasHeader('X-Login-Context')) && $request->header('X-Login-Context') !== $request->session()->get('partition')) {
                abort(409);
            }
        }

        return $next($request);
    }
}
