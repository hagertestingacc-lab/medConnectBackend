<?php

namespace App\Http\Middleware;

use App\Support\LogSanitizer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class RequestLoggingMiddleware
{
    public const REQUEST_ID_ATTRIBUTE = 'request_log_id';

    private const STARTED_AT_ATTRIBUTE = 'request_log_started_at';

    public const EXCEPTION_CLASS_ATTRIBUTE = 'request_log_exception_class';

    private const VALIDATION_FIELDS_ATTRIBUTE = 'request_log_validation_fields';

    public function handle(Request $request, Closure $next): Response
    {
        $requestId = $request->header('X-Vercel-Id');

        if (!is_string($requestId) || !preg_match('/^[A-Za-z0-9._:-]{1,128}$/', $requestId)) {
            $requestId = (string) Str::uuid();
        }

        $request->attributes->set(self::REQUEST_ID_ATTRIBUTE, $requestId);
        $request->attributes->set(self::STARTED_AT_ATTRIBUTE, hrtime(true));

        try {
            $response = $next($request);
            $response->headers->set('X-Request-Id', $requestId);

            return $response;
        } catch (Throwable $exception) {
            $request->attributes->set(self::EXCEPTION_CLASS_ATTRIBUTE, $exception::class);

            if ($exception instanceof ValidationException) {
                $fields = array_keys($exception->errors());
                $fields = array_values(array_filter(
                    $fields,
                    static fn (string $field): bool => !LogSanitizer::isSensitiveField($field)
                ));
                $request->attributes->set(self::VALIDATION_FIELDS_ATTRIBUTE, $fields);
            }

            throw $exception;
        }
    }

    public function terminate(Request $request, Response $response): void
    {
        $requestId = (string) $request->attributes->get(self::REQUEST_ID_ATTRIBUTE, Str::uuid());

        $status = $response->getStatusCode();
        $startedAt = (int) $request->attributes->get(self::STARTED_AT_ATTRIBUTE, hrtime(true));
        $validationFields = $request->attributes->get(self::VALIDATION_FIELDS_ATTRIBUTE);

        if (!is_array($validationFields) && $status === 422 && $response instanceof JsonResponse) {
            $responseData = $response->getData(true);

            if (is_array($responseData['errors'] ?? null)) {
                $validationFields = array_values(array_filter(
                    array_keys($responseData['errors']),
                    static fn ($field): bool => !LogSanitizer::isSensitiveField((string) $field)
                ));
                $request->attributes->set(self::EXCEPTION_CLASS_ATTRIBUTE, ValidationException::class);
            }
        }

        $context = [
            'request_id' => $requestId,
            'method' => $request->method(),
            'path' => self::safePath($request),
            'route_name' => $request->route()?->getName(),
            'status' => $status,
            'duration_ms' => round((hrtime(true) - $startedAt) / 1_000_000, 2),
            'user_id' => $request->user()?->getAuthIdentifier(),
            'ip' => $request->ip(),
            'exception_class' => $request->attributes->get(self::EXCEPTION_CLASS_ATTRIBUTE),
        ];

        if (is_array($validationFields)) {
            $context['validation_failed_fields'] = $validationFields;
        }

        if ($status >= 500) {
            Log::error('HTTP request completed', $context);
        } elseif ($status >= 400) {
            Log::warning('HTTP request completed', $context);
        } else {
            Log::info('HTTP request completed', $context);
        }
    }

    public static function safePath(Request $request): string
    {
        $path = '/'.ltrim($request->path(), '/');
        $route = $request->route();

        if ($route !== null) {
            foreach ($route->parameters() as $name => $value) {
                if (!LogSanitizer::isSensitiveField((string) $name) || !is_scalar($value)) {
                    continue;
                }

                foreach (array_unique([(string) $value, rawurlencode((string) $value)]) as $sensitiveValue) {
                    if ($sensitiveValue !== '') {
                        $path = str_replace($sensitiveValue, '[REDACTED]', $path);
                    }
                }
            }
        }

        return LogSanitizer::redact($path);
    }
}
