<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

class ApiAuthentication
{
    public function handle(Request $request, Closure $next)
    {
        // Prevent redirects and validation input flashing for API clients without Accept.
        $request->headers->set('Accept', 'application/json');
        $guards = config('sanctum.guard');
        if ($request->headers->has('Authorization') || $request->is('api/mobile/*')) {
            config(['sanctum.guard' => []]);
        }
        try {
            $response = $this->dispatch($request, $next);
        } finally {
            config(['sanctum.guard' => $guards]);
        }
        $response->headers->set('Cache-Control', 'private, no-store');
        if ($request->attributes->get('session_write_failed')) {
            foreach ([config('session.cookie'), 'XSRF-TOKEN'] as $name) {
                $response->headers->removeCookie($name);
            }
            $response->setData(['code' => 200, 'message' => '已领取，请保存饼干后手动导入', 'data' => [
                'binggan' => $request->attributes->get('new_binggan'), 'manual_login' => true,
            ]]);
        }
        if ($request->attributes->get('discard_session')) {
            foreach ([config('session.cookie'), 'XSRF-TOKEN'] as $name) {
                $response->headers->clearCookie($name, '/', null, config('session.secure') ?? false);
            }
        }

        return $response;
    }

    private function dispatch(Request $request, Closure $next)
    {
        $entry = $request->is('api/login', 'api/user/register', 'api/invite/redeem', 'api/session/migrate');
        if ($request->headers->has('Authorization')) {
            if ($entry || $request->is('api/session', 'api/logout')) {
                abort(403);
            }
            if (! preg_match('/^Bearer [^\s,]+$/iD', $request->header('Authorization'))) {
                abort(401);
            }
            if (! $request->is('api/mobile/*') && ! $request->user('sanctum')) {
                $legacy = \Laravel\Sanctum\PersonalAccessToken::findToken($request->bearerToken());
                if ($legacy?->client_type === 'web' && \App\Services\WebSession::migrationOpen()
                    && $legacy->created_at?->gt(now()->subDays(30))
                    && (! $legacy->expires_at || $legacy->expires_at->isFuture())) {
                    return response()->json(['code' => 409, 'message' => '登录方式已升级，请刷新页面完成迁移。'], 409);
                }
                abort(401);
            }

            return $next($request);
        }

        if ($request->is('api/mobile/*')) {
            return $next($request);
        }
        if (! $request->cookies->has(config('session.cookie')) && ! $entry) {
            return $next($request);
        }

        $origin = $request->getSchemeAndHttpHost();
        $referer = $request->header('Referer');
        if (! EnsureFrontendRequestsAreStateful::fromFrontend($request)
            || $request->header('Origin', $origin) !== $origin
            || ($referer && ! str_starts_with($referer, $origin.'/'))) {
            abort(403);
        }
        if (! $request->cookies->has(config('session.cookie'))) {
            abort(419);
        }

        return app(EnsureFrontendRequestsAreStateful::class)->handle($request, $next);
    }
}
