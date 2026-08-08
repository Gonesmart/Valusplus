<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\DepositService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class TransactPayWebhookController extends Controller
{
    public function __construct(private readonly DepositService $deposits) {}

    /**
     * TransactPay posts payment events here. There is NO signature/HMAC on the
     * payload, so this endpoint does not trust it — it logs the raw body and
     * hands off to DepositService, which independently calls the verify API
     * before any wallet is credited.
     */
    public function __invoke(Request $request): JsonResponse
    {
        try {
            $this->deposits->handleWebhook($request->all());
        } catch (Throwable $e) {
            // A 5xx tells TransactPay to retry later (e.g. transient verify
            // failure). Idempotency makes the retry safe. The raw payload was
            // already persisted to webhook_logs before this point.
            report($e);
            Log::error('TransactPay webhook processing failed', ['message' => $e->getMessage()]);

            return response()->json(['status' => 'error'], 500);
        }

        // Always 200 once handled — idempotency guards against duplicate deliveries.
        return response()->json(['status' => 'ok']);
    }
}
