<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class LoggingTest extends TestCase
{
    public function test_successful_request_is_logged_with_info_level(): void
    {
        Log::spy();

        $response = $this->get('/up');

        $response->assertOk()->assertHeader('X-Request-Id');
        Log::shouldHaveReceived('info')->once()->withArgs(
            static fn (string $message, array $context): bool =>
                $message === 'HTTP request completed' && $context['status'] === 200
        );
    }

    public function test_validation_failure_logs_only_safe_field_names(): void
    {
        Log::spy();
        $password = 'do-not-log-password-value';
        $token = 'do-not-log-token-value';

        $response = $this->postJson('/api/v1/doctor/login', [
            'email' => 'invalid-email',
            'password' => $password,
            'token' => $token,
            'role' => 'invalid-role',
        ]);

        $response->assertUnprocessable();
        Log::shouldHaveReceived('warning')->once()->withArgs(
            static function (string $message, array $context) use ($password, $token): bool {
                $serializedContext = json_encode($context);

                return $message === 'HTTP request completed'
                    && $context['status'] === 422
                    && $context['validation_failed_fields'] === ['email', 'role']
                    && !str_contains($serializedContext, $password)
                    && !str_contains($serializedContext, $token);
            }
        );
    }

    public function test_unhandled_exception_is_logged_with_trace(): void
    {
        Log::spy();
        Route::get('/__logging-test/exception', static function (): void {
            throw new RuntimeException('Logging test exception');
        });

        $response = $this->get('/__logging-test/exception');

        $response->assertInternalServerError()->assertHeader('X-Request-Id');
        Log::shouldHaveReceived('error')->atLeast()->once()->withArgs(
            static fn (string $message, array $context): bool =>
                $message === 'Unhandled exception'
                && $context['exception_class'] === RuntimeException::class
                && $context['message'] === 'Logging test exception'
                && count($context['trace']) > 0
                && $context['path'] === '/__logging-test/exception'
        );
    }
}
