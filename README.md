# MedConnect

A B2B marketplace that connects doctors with medical equipment suppliers. Built as a graduation project.

## Features

- **Verified accounts:** license and tax verification for suppliers and doctors
- **Multi-supplier ordering:** one order can include items from several suppliers, with partial cancellation
- **Rental system:** rent equipment, extend rentals, and pay online through Fawaterk (webhooks with idempotency guards)
- **Auto-cancellation:** pending orders are cancelled automatically
- **Restock notifications:** users are notified when out-of-stock products return
- **Custom requests:** doctors can request equipment that is not in the catalog
- **Real-time chat:** doctor-supplier messaging powered by Pusher
- **Scheduled jobs:** rental reminders and auto-archiving of out-of-stock products

## Tech Stack

| Layer | Technology |
|-------|------------|
| Backend | Laravel (REST API, JWT auth) |
| Web | Next.js / React |
| Mobile | Flutter |
| Database | TiDB Cloud (MySQL compatible) |
| Real-time | Pusher |
| Media | Cloudinary |
| Payments | Fawaterk |
| Hosting | Vercel |

## Sentry logging

The Sentry Laravel SDK reports uncaught exceptions automatically. For exceptions
that are caught and handled, call Laravel's `report($exception)` so they are sent
to Sentry with their stack trace. Keep log messages stable and put useful,
non-sensitive identifiers in structured context; do not log credentials, tokens,
payment payloads, or personal data.

The `sentry_logs` channel is available for structured Sentry logs. Enable it in
the deployment environment with `SENTRY_ENABLE_LOGS=true`; the channel defaults
to warning and above (override with `SENTRY_LOG_LEVEL`).

```php
use Illuminate\Support\Facades\Log;

try {
    // Perform an operation.
} catch (\Throwable $exception) {
    // Captures the exception and stack trace; don't also log/capture it separately.
    report($exception);
}

// For non-exception events, send a stable message and safe structured context.
Log::channel('sentry_logs')->warning('External service returned a retryable response.', [
    'service' => 'example',
    'operation' => 'create',
    'status_code' => 503,
]);
```
