<?php

return [
    'pending_expiry_minutes' => env('ORDER_PENDING_EXPIRY_MINUTES', 120),
    'invoice_expire' => env('ORDER_INVOICE_EXPIRE', '+2 hours'),
];
