<?php

use App\Http\Controllers\Api\V1\SmsApiController;
use Illuminate\Support\Facades\Route;

/*
 * Public SMS reseller API (v1). Every route authenticates by API key
 * (api.key), is gated by a scope (api.scope:*), and is rate-limited per key.
 * All of it delegates to the existing SMS engine; nothing here re-implements
 * provider or wallet logic. Exceptions render as JSON (see bootstrap/app.php).
 */
Route::prefix('v1/sms')->middleware('api.key')->group(function () {
    Route::get('services', [SmsApiController::class, 'services'])
        ->middleware(['api.scope:sms:read', 'throttle:sms-api']);

    Route::get('availability', [SmsApiController::class, 'availability'])
        ->middleware(['api.scope:sms:read', 'throttle:sms-api']);

    Route::get('balance', [SmsApiController::class, 'balance'])
        ->middleware(['api.scope:sms:balance', 'throttle:sms-api']);

    Route::post('orders', [SmsApiController::class, 'purchase'])
        ->middleware(['api.scope:sms:purchase', 'throttle:sms-api-purchase']);

    Route::get('orders/{order}', [SmsApiController::class, 'show'])
        ->middleware(['api.scope:sms:read', 'throttle:sms-api-poll']);

    Route::get('orders/{order}/messages', [SmsApiController::class, 'messages'])
        ->middleware(['api.scope:sms:read', 'throttle:sms-api-poll']);

    Route::post('orders/{order}/cancel', [SmsApiController::class, 'cancel'])
        ->middleware(['api.scope:sms:cancel', 'throttle:sms-api']);
});
