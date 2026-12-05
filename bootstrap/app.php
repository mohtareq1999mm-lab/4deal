<?php

use App\Support\Api\ApiException;
use App\Support\Api\ApiResponse;
use App\Support\Api\ErrorCode;
use App\Support\Http\Middleware\RequestId;
use App\Support\Http\Middleware\SetLocale;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: env('TRUSTED_PROXIES') === '*' ? '*' : array_filter(explode(',', (string) env('TRUSTED_PROXIES'))));
        $middleware->prepend([RequestId::class, SetLocale::class]);
        $middleware->throttleApi('api');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! ($request->is('api/*') || $request->expectsJson())) {
                return null;
            }

            return match (true) {
                $e instanceof ApiException => ApiResponse::error($e->errorCode, $e->errors, $e->meta),
                $e instanceof ValidationException => ApiResponse::error(ErrorCode::ValidationFailed, $e->errors()),
                $e instanceof AuthenticationException => ApiResponse::error(ErrorCode::Unauthenticated),
                $e instanceof AccessDeniedHttpException, $e instanceof UnauthorizedException => ApiResponse::error(ErrorCode::Forbidden),
                $e instanceof NotFoundHttpException => ApiResponse::error(ErrorCode::NotFound),
                $e instanceof MethodNotAllowedHttpException => ApiResponse::error(ErrorCode::MethodNotAllowed),
                $e instanceof TooManyRequestsHttpException => ApiResponse::error(
                    ErrorCode::TooManyRequests,
                    meta: ['retry_after' => (int) ($e->getHeaders()['Retry-After'] ?? 0)],
                ),
                default => ApiResponse::error(ErrorCode::ServerError),
            };
        });
    })->create();
