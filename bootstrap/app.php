<?php

use App\Exceptions\BusinessRuleException;
use App\Http\ApiResponse;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(AssignRequestId::class);
        $middleware->alias(['active' => EnsureUserIsActive::class, 'onboarding' => \App\Http\Middleware\TrackOnboarding::class]);
        $middleware->redirectGuestsTo(fn () => route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $isApi = fn (Request $request) => $request->is('api/*') || $request->expectsJson();

        // Lỗi nghiệp vụ trên web: quay lại form với thông báo.
        $exceptions->render(function (BusinessRuleException $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
            }

            return back()->withInput()->with('error', $e->getMessage());
        });

        // API: định dạng lỗi thống nhất, không trả stack trace.
        $exceptions->render(function (Throwable $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }

            return match (true) {
                $e instanceof ValidationException => ApiResponse::error('VALIDATION_ERROR', 'Dữ liệu không hợp lệ', 422, $e->errors()),
                $e instanceof AuthenticationException => ApiResponse::error('UNAUTHENTICATED', 'Chưa đăng nhập', 401),
                $e instanceof AuthorizationException, $e instanceof AccessDeniedHttpException => ApiResponse::error('FORBIDDEN', 'Bạn không có quyền thực hiện thao tác này', 403),
                $e instanceof ModelNotFoundException, $e instanceof NotFoundHttpException => ApiResponse::error('NOT_FOUND', 'Không tìm thấy dữ liệu', 404),
                $e instanceof ThrottleRequestsException => ApiResponse::error('RATE_LIMITED', 'Quá nhiều yêu cầu, vui lòng thử lại sau', 429),
                $e instanceof HttpExceptionInterface => ApiResponse::error('HTTP_ERROR', $e->getMessage() ?: 'Lỗi yêu cầu', $e->getStatusCode()),
                default => config('app.debug') ? null : ApiResponse::error('SERVER_ERROR', 'Lỗi hệ thống', 500),
            };
        });
    })->create();
