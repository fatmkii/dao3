<?php

use App\Common\ResponseCode;
use App\Http\Middleware\CheckBinggan;
use App\Http\Middleware\MonitorUserShow;
use App\Http\Middleware\RecordPostActivity;
use App\Http\Middleware\ThrottlePost;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

$isInviteApi = static fn (Request $request): bool => $request->routeIs('admin.invites.store', 'invite.redeem');

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->prepend(MonitorUserShow::class);
        $middleware->api(prepend: [\App\Http\Middleware\ApiAuthentication::class]);
        $middleware->web(append: [\App\Http\Middleware\ValidateWebSession::class]);
        $middleware->alias([
            'CheckBinggan' => CheckBinggan::class,
            'ThrottlePost' => ThrottlePost::class,
            'RecordPostActivity' => RecordPostActivity::class,
        ]);
        // $middleware->priority([
        //     \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class, //需要先执行过auth，才能在获得$request->user()
        //     \Illuminate\Auth\Middleware\Authorize::class,
        //     \App\Http\Middleware\CheckBinggan::class,
        // ]);
        $middleware->trimStrings(except: [
            //对于创建大喇叭，此处关闭laravel的内置中间件。它会自动trim字符串
            fn (Request $request) => $request->is('api/loudspeaker/create'),
            fn (Request $request) => $request->is('api/threads/*/first-post'),
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) use ($isInviteApi) {

        $exceptions->respond(function ($response) {
            if (request()->is('api/*', 'sanctum/*')) {
                $response->headers->set('Cache-Control', 'private, no-store');
            }

            return $response;
        });

        $exceptions->report(function (PDOException|RedisException $e) use ($isInviteApi) {
            $request = request();
            if ($isInviteApi($request)) {
                // Storage exceptions can include the invite code, email or binggan in their bindings.
                Log::error('Invitation registration storage error', [
                    'route' => $request->route()->getName(),
                    'exception_class' => $e::class,
                    'sql_state' => $e instanceof PDOException ? ($e->errorInfo[0] ?? null) : null,
                ]);

                return false;
            }
        });

        $exceptions->report(function (Throwable $e) {
            if (app()->runningInConsole() && ! app()->runningUnitTests()) {
                return;
            }
            Log::error('Request failed', [
                'route' => request()->route()?->uri(),
                'request_id' => request()->attributes->get('user_show_request_id'),
                'exception_class' => $e::class,
            ]);

            return false;
        });

        $exceptions->render(function (PDOException|RedisException $e, Request $request) use ($isInviteApi) {
            if ($isInviteApi($request)) {
                return response()->json([
                    'code' => $e instanceof PDOException ? ResponseCode::DATABASE_FAILED : ResponseCode::DEFAULT,
                    'message' => '暂时无法处理邀请码，请稍后再试。',
                ], 500);
            }
        });

        $exceptions->render(function (Throwable $e, Request $request) {
            if (method_exists($e, 'render') || ! $request->is('api/*', 'sanctum/*') || $e instanceof \Illuminate\Auth\AuthenticationException
                || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Http\Exceptions\HttpResponseException) {
                return;
            }
            $status = $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface ? $e->getStatusCode() : 500;

            return response()->json([
                'code' => $e instanceof QueryException ? ResponseCode::DATABASE_FAILED : $status,
                'message' => match ($status) {
                    401 => '登录已失效',403 => '请求被拒绝',419 => '请刷新页面后重试',429 => '请求太频繁，请稍后再试',
                    default => '请求失败，请核实操作结果',
                },
            ], $status, $status === 429 ? $e->getHeaders() : []);
        });
    })->create();
