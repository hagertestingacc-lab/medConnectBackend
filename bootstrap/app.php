<?php

use App\Http\Middleware\DumpRequestData;
use App\Http\Middleware\RequestLoggingMiddleware;
use App\Support\LogSanitizer;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Log;
use Sentry\Laravel\Integration;
use Symfony\Component\HttpFoundation\Request;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        channels: __DIR__.'/../routes/channels.php',
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Register Sanctum middleware for API authentication
        $middleware->statefulApi();

        $middleware->alias([
            'auth' => \Illuminate\Auth\Middleware\Authenticate::class,
            'adminAuth' => \App\Http\Middleware\adminAuth::class,
            'supplierAuth' => \App\Http\Middleware\supplierAuth::class,
            'doctorAuth' => \App\Http\Middleware\doctorAuth::class,
            'adminSupplierAuth' => \App\Http\Middleware\adminSupplierAuth::class,
            'passwordAuth' => \App\Http\Middleware\passwordAuth::class,
            'isProductExists' => \App\Http\Middleware\isProductExists::class,
            'CancelExpiredOrders' => \App\Http\Middleware\CancelExpiredOrders::class,
        ]);

        $middleware->prependToPriorityList(
            \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            DumpRequestData::class
        );

        $middleware->append(RequestLoggingMiddleware::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        Integration::handles($exceptions);

        $exceptions->reportable(function (\Throwable $exception): void {
            $request = request();
            $request->attributes->set(RequestLoggingMiddleware::EXCEPTION_CLASS_ATTRIBUTE, $exception::class);
            $trace = array_slice($exception->getTrace(), 0, 15);
            $trace = array_map(static function (array $frame): string {
                $location = isset($frame['file'], $frame['line'])
                    ? $frame['file'].'('.$frame['line'].')'
                    : '[internal]';
                $call = ($frame['class'] ?? '').($frame['type'] ?? '').($frame['function'] ?? '{closure}');

                return LogSanitizer::redact($location.': '.$call.'()');
            }, $trace);

            Log::error('Unhandled exception', [
                'message' => LogSanitizer::redact($exception->getMessage()),
                'exception_class' => $exception::class,
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'trace' => $trace,
                'request_id' => $request->attributes->get(RequestLoggingMiddleware::REQUEST_ID_ATTRIBUTE),
                'path' => RequestLoggingMiddleware::safePath($request),
                'user_id' => $request->user()?->getAuthIdentifier(),
            ]);
        });

        $exceptions->respond(function ($response, \Throwable $exception, Request $request) {
            $requestId = $request->attributes->get(RequestLoggingMiddleware::REQUEST_ID_ATTRIBUTE);

            if (is_string($requestId)) {
                $response->headers->set('X-Request-Id', $requestId);
            }

            return $response;
        });

        $exceptions->renderable(function (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'error' => 'Resource not found' . $e->getMessage()
                ], 404);
            }
        });
    })->create();



// Add this block before return:
/* $app->useStoragePath('/tmp');
 */
return $app;
