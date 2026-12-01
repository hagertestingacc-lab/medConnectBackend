<?php

namespace App\Support;

final class LogSanitizer
{
    private const SENSITIVE_FIELDS = [
        'password',
        'token',
        'otp',
        'secret',
        'authorization',
    ];

    public static function redact(string $value): string
    {
        $value = preg_replace(
            '/(["\']?[\w.-]*(?:password|token|otp|secret|authorization)[\w.-]*["\']?\s*(?:=>|[:=])\s*)(?:Bearer\s+[A-Za-z0-9._~+\/=-]+|"[^"]*"|\'[^\']*\'|[^\s,;&}]+)/i',
            '$1[REDACTED]',
            $value
        ) ?? '[REDACTED]';

        $value = preg_replace('/\bBearer\s+[A-Za-z0-9._~+\/=-]+/i', 'Bearer [REDACTED]', $value) ?? '[REDACTED]';

        return preg_replace('/(https?:\/\/)[^\/@\s]+@/i', '$1[REDACTED]@', $value) ?? '[REDACTED]';
    }

    public static function isSensitiveField(string $field): bool
    {
        $field = strtolower($field);

        foreach (self::SENSITIVE_FIELDS as $sensitiveField) {
            if (str_contains($field, $sensitiveField)) {
                return true;
            }
        }

        return false;
    }
}
