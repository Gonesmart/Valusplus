<?php

namespace App\Http\Controllers\Webhooks;

use App\Enums\DepositStatus;
use App\Enums\WebhookSource;
use App\Http\Controllers\Controller;
use App\Models\WebhookLog;
use App\Services\DepositService;
use App\Services\PaymentGateways\NowPaymentsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * NOWPayments IPN endpoint. Verifies the `x-nowpayments-sig` header against
 * the raw body before doing anything else — an unverified payload never
 * reaches DepositService, never a deposit lookup, never a gateway call. A
 * verified payment_id is re-verified server-side via
 * DepositService::creditCrypto() (the payload's own status/amount are never
 * trusted) before any wallet is touched. On the logged WebhookLog,
 * "processed" means money was actually credited — the returned deposit is
 * non-null AND DepositStatus::Completed — not merely that the payload
 * parsed or the signature checked out.
 */
class NowPaymentsWebhookController extends Controller
{
    public function __invoke(Request $request, NowPaymentsService $nowPayments, DepositService $deposits): JsonResponse
    {
        $rawBody = $request->getContent();
        $verified = $nowPayments->verifyIpnSignature($rawBody, $request->header('x-nowpayments-sig'));

        if (! $verified) {
            Log::warning('NOWPayments webhook signature verification failed', ['raw_body' => $rawBody]);

            WebhookLog::create([
                'source' => WebhookSource::NowPayments,
                'payload' => $request->all(),
                'verified' => false,
                'processed' => false,
            ]);

            return response()->json(['status' => 'ok']);
        }

        $decoded = json_decode($rawBody, true);
        $decoded = is_array($decoded) ? $decoded : [];

        $paymentId = $decoded['payment_id'] ?? null;
        $deposit = null;

        if (! is_scalar($paymentId)) {
            Log::warning('NOWPayments webhook payload missing a scalar payment_id', [
                'raw_body' => $decoded === [] ? $rawBody : $decoded,
            ]);
        } else {
            try {
                $deposit = $deposits->creditCrypto((string) $paymentId);
            } catch (Throwable $e) {
                Log::error('NOWPayments webhook creditCrypto threw', [
                    'payment_id' => (string) $paymentId,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        WebhookLog::create([
            'source' => WebhookSource::NowPayments,
            'payload' => $decoded,
            'verified' => true,
            'processed' => $deposit !== null && $deposit->status === DepositStatus::Completed,
        ]);

        return response()->json(['status' => 'ok']);
    }
}
