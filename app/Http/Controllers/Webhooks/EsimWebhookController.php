<?php

namespace App\Http\Controllers\Webhooks;

use App\Enums\EsimOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\EsimOrder;
use App\Models\EsimProfile;
use App\Models\EsimWebhookEvent;
use App\Services\Esim\EsimOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * eSIM provider webhooks (eSIM Access ORDER_STATUS / ESIM_STATUS / DATA_USAGE /
 * VALIDITY_USAGE; eSIM Go usage callbacks).
 *
 * Same trust model as every other webhook here (MASTER §40): the payload is a
 * TRIGGER ONLY. We log it, dedupe it, resolve WHICH order it refers to, then
 * re-verify the real state through our own provider call
 * (EsimOrderService::checkOrderStatus), which is what completes/refunds an
 * order. checkOrderStatus guards terminal states, so duplicate deliveries are
 * idempotent and no money logic lives here. Usage-only events just refresh the
 * profile snapshot, they never move money.
 */
class EsimWebhookController extends Controller
{
    public function __construct(private readonly EsimOrderService $orders) {}

    public function esimaccess(Request $request): JsonResponse
    {
        return $this->handle($request, 'esim_access');
    }

    public function esimgo(Request $request): JsonResponse
    {
        return $this->handle($request, 'esim_go');
    }

    private function handle(Request $request, string $source): JsonResponse
    {
        $payload = $request->all();

        $eventType = (string) ($payload['notifyType'] ?? $payload['type'] ?? $payload['event'] ?? 'UNKNOWN');
        $reference = $this->extractReference($payload);
        $transactionId = $this->stringOrNull($payload['transactionId'] ?? $payload['reference'] ?? null);

        // Idempotent log: a replayed event collides on the unique dedupe key and
        // is treated as already-seen rather than reprocessed.
        $event = EsimWebhookEvent::query()->firstOrCreate(
            ['source' => $source, 'event_type' => $eventType, 'provider_reference' => $reference],
            ['transaction_id' => $transactionId, 'payload' => $payload, 'verified' => false, 'processed' => false],
        );

        if (! $event->wasRecentlyCreated && $event->processed) {
            return response()->json(['status' => 'duplicate']);
        }

        // Usage/validity events only refresh the profile snapshot, no money.
        if (in_array($eventType, ['DATA_USAGE', 'VALIDITY_USAGE', 'ESIM_STATUS'], true)) {
            $this->refreshUsage($payload);
            $event->update(['verified' => true, 'processed' => true]);

            return response()->json(['status' => 'ok']);
        }

        $order = $this->resolveOrder($source, $reference, $transactionId);

        if ($order === null) {
            Log::warning('esim.webhook.unknown_order', ['source' => $source, 'reference' => $reference]);

            return response()->json(['status' => 'ignored']);
        }

        try {
            $updated = $this->orders->checkOrderStatus($order);
        } catch (Throwable $e) {
            report($e);

            // 5xx asks the provider to retry; idempotency makes that safe.
            return response()->json(['status' => 'error'], 500);
        }

        $event->update([
            'verified' => true,
            'processed' => $updated->status !== EsimOrderStatus::Provisioning,
        ]);

        return response()->json(['status' => 'ok']);
    }

    private function resolveOrder(string $source, ?string $reference, ?string $transactionId): ?EsimOrder
    {
        $query = EsimOrder::query()->where('provider', $source);

        if ($transactionId !== null) {
            $order = (clone $query)->where('transaction_id', $transactionId)->first();
            if ($order !== null) {
                return $order;
            }
        }

        return $reference !== null
            ? $query->where('provider_order_ref', $reference)->first()
            : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function refreshUsage(array $payload): void
    {
        $iccid = $this->stringOrNull($payload['iccid'] ?? null);

        if ($iccid === null) {
            return;
        }

        $profile = EsimProfile::query()->where('iccid', $iccid)->first();

        if ($profile === null) {
            return;
        }

        // Re-verify against the provider rather than trusting the payload's
        // numbers, then persist the snapshot.
        try {
            $usage = app(\App\Services\Esim\EsimProviderManager::class)
                ->driver($profile->provider)
                ->getUsage($iccid);
        } catch (Throwable $e) {
            report($e);

            return;
        }

        $profile->fill(array_filter([
            'data_amount_bytes' => $usage->dataAmountBytes,
            'data_used_bytes' => $usage->dataUsedBytes,
            'expires_at' => $usage->expiresAt,
            'status' => $usage->status,
            'usage_synced_at' => now(),
        ], fn ($v) => $v !== null))->save();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractReference(array $payload): ?string
    {
        foreach (['orderNo', 'orderReference', 'iccid', 'esimTranNo'] as $field) {
            $value = $payload[$field] ?? null;
            if (! is_array($value) && (string) $value !== '') {
                return (string) $value;
            }
        }

        return null;
    }

    private function stringOrNull(mixed $value): ?string
    {
        return (! is_array($value) && $value !== null && (string) $value !== '') ? (string) $value : null;
    }
}
