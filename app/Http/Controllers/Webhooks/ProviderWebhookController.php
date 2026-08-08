<?php

namespace App\Http\Controllers\Webhooks;

use App\Enums\OrderStatus;
use App\Enums\WebhookSource;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\WebhookLog;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Receives status webhooks from SMSPool and Get A Text.
 *
 * Same trust model as the TransactPay webhook: the payload is a TRIGGER ONLY,
 * never trusted. We log the raw body, resolve WHICH of our orders it refers to,
 * then re-verify the real status through our own provider call
 * (OrderService::checkOrderStatus) — which is what actually writes the code on
 * completion or auto-refunds on expiry/cancel. checkOrderStatus guards terminal
 * states, so duplicate deliveries are idempotent and no new money logic lives
 * here. (A status poll is not a purchase, so it's allowed under the live-key
 * guardrail; tests exercise it via FakeSmsProvider.)
 */
class ProviderWebhookController extends Controller
{
    public function __construct(private readonly OrderService $orders) {}

    public function smspool(Request $request): JsonResponse
    {
        return $this->handle($request, WebhookSource::SmsPool, 'smspool');
    }

    public function getatext(Request $request): JsonResponse
    {
        return $this->handle($request, WebhookSource::GetAText, 'getatext');
    }

    /**
     * Daisy's webhook (activationId/messageId/service/text/code/country/receivedAt,
     * no signature) is a trigger only, same as the others — handle() always
     * re-verifies via OrderService::checkOrderStatus() and never acts on the payload.
     */
    public function daisy(Request $request): JsonResponse
    {
        return $this->handle($request, WebhookSource::Daisy, 'daisy');
    }

    private function handle(Request $request, WebhookSource $source, string $provider): JsonResponse
    {
        $payload = $request->all();

        $log = WebhookLog::create([
            'source' => $source,
            'payload' => $payload,
            'verified' => false,
            'processed' => false,
        ]);

        $providerOrderId = $this->extractOrderId($payload);

        if ($providerOrderId === null) {
            Log::warning('Provider webhook missing a resolvable order id', [
                'webhook_log_id' => $log->id,
                'source' => $source->value,
            ]);

            return response()->json(['status' => 'ignored']);
        }

        $order = Order::query()
            ->where('provider', $provider)
            ->where('provider_order_id', $providerOrderId)
            ->first();

        if ($order === null) {
            Log::warning('Provider webhook for an unknown order', [
                'webhook_log_id' => $log->id,
                'provider' => $provider,
                'provider_order_id' => $providerOrderId,
            ]);

            return response()->json(['status' => 'ignored']);
        }

        try {
            $updated = $this->orders->checkOrderStatus($order);
        } catch (Throwable $e) {
            // 5xx tells the provider to retry; idempotency makes that safe. The
            // raw payload was already persisted above.
            report($e);
            Log::error('Provider webhook status re-verify failed', [
                'webhook_log_id' => $log->id,
                'order_id' => $order->id,
                'message' => $e->getMessage(),
            ]);

            return response()->json(['status' => 'error'], 500);
        }

        $log->update([
            // We independently re-verified the order against the provider.
            'verified' => true,
            // "processed" = the order moved off pending (code arrived / refunded).
            'processed' => $updated->status !== OrderStatus::Pending,
        ]);

        return response()->json(['status' => 'ok']);
    }

    /**
     * Provider payloads vary in shape (and `data` vs `Data` wrapping). Pull the
     * provider-side order id from whichever common field is present — Get A Text
     * sends `id`, SMSPool's order id may arrive as `order_id`/`orderid`. Tolerant
     * by design because the id only tells us WHICH order to re-verify; the real
     * status comes from our own call.
     *
     * @param  array<string, mixed>  $payload
     */
    private function extractOrderId(array $payload): ?string
    {
        $data = $payload['data'] ?? $payload['Data'] ?? $payload;

        if (! is_array($data)) {
            $data = $payload;
        }

        foreach (['order_id', 'orderid', 'orderId', 'activationId', 'id'] as $field) {
            if (isset($data[$field]) && ! is_array($data[$field]) && (string) $data[$field] !== '') {
                return (string) $data[$field];
            }
        }

        return null;
    }
}
