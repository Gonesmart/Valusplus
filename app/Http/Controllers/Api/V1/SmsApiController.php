<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\InsufficientBalanceException;
use App\Exceptions\NoProviderAvailableException;
use App\Http\Controllers\Api\Concerns\RespondsWithApiJson;
use App\Http\Controllers\Controller;
use App\Models\CanonicalService;
use App\Models\IdempotencyKey;
use App\Models\Order;
use App\Services\CanonicalCatalog;
use App\Services\OrderService;
use App\Services\PricingCalculator;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Public SMS reseller API (v1). A thin, authorization- and idempotency-safe
 * layer OVER the existing SMS engine, it never duplicates provider or money
 * logic: purchases go through OrderService::purchaseCheapest (which debits the
 * reseller's existing wallet and auto-refunds on failure), reads go through
 * CanonicalCatalog. Real provider names are never exposed.
 */
class SmsApiController extends Controller
{
    use RespondsWithApiJson;

    public function __construct(
        private readonly CanonicalCatalog $catalog,
        private readonly OrderService $orders,
        private readonly PricingCalculator $pricing,
    ) {}

    /** GET /services[?country=&q=] — catalogue of services (with price when a country is given). */
    public function services(Request $request): JsonResponse
    {
        $country = $request->query('country');
        $search = $request->query('q');

        if (is_string($country) && trim($country) !== '') {
            $items = $this->catalog->availableForCountry($country, is_string($search) ? $search : null)
                ->map(fn (array $row) => [
                    'id' => $row['canonical']->id,
                    'slug' => $row['canonical']->slug,
                    'name' => $row['canonical']->name,
                    'price_ngn' => $this->ngn($row['offer']->userPrice),
                ])->values();

            return $this->ok(['country' => $country, 'services' => $items]);
        }

        $services = CanonicalService::query()
            ->where('is_active', true)
            ->whereHas('services', fn ($q) => $q->where('is_active', true))
            ->when(is_string($search) && trim($search) !== '', fn ($q) => $q->where('name', 'like', '%'.trim($search).'%'))
            ->orderBy('name')
            ->limit(500)
            ->get(['id', 'slug', 'name']);

        return $this->ok(['services' => $services]);
    }

    /** GET /availability?service=&country= — is a service in stock for a country, and at what price. */
    public function availability(Request $request): JsonResponse
    {
        $data = $request->validate([
            'service' => ['required', 'string', 'max:100'],
            'country' => ['required', 'string', 'max:100'],
        ]);

        $canonical = $this->resolveService($data['service']);
        if ($canonical === null) {
            return $this->fail('SERVICE_NOT_FOUND', 'Unknown service.', 404);
        }

        $offer = $this->catalog->cheapestOffer($canonical, $data['country']);

        return $this->ok([
            'service' => $this->serviceStub($canonical),
            'country' => $data['country'],
            'available' => $offer !== null,
            'price_ngn' => $offer !== null ? $this->ngn($offer->userPrice) : null,
        ]);
    }

    /** GET /balance — the reseller's wallet balance (the same wallet the storefront uses). */
    public function balance(Request $request): JsonResponse
    {
        return $this->ok([
            'currency' => 'NGN',
            'balance' => $this->ngn((float) $request->user()->balance),
        ]);
    }

    /** POST /orders {service, country} — buy a number. Idempotent on Idempotency-Key. */
    public function purchase(Request $request): JsonResponse
    {
        $data = $request->validate([
            'service' => ['required', 'string', 'max:100'],
            'country' => ['required', 'string', 'max:100'],
        ]);

        $canonical = $this->resolveService($data['service']);
        if ($canonical === null) {
            return $this->fail('SERVICE_NOT_FOUND', 'Unknown service.', 404);
        }

        $user = $request->user();
        $idempotencyKey = $request->header('Idempotency-Key');
        $reservation = null;

        if (is_string($idempotencyKey) && $idempotencyKey !== '') {
            $existing = IdempotencyKey::where('user_id', $user->id)->where('key', $idempotencyKey)->first();

            if ($existing !== null) {
                return $existing->order_id !== null
                    ? response()->json($existing->response, $existing->response_code)
                    : $this->fail('IN_PROGRESS', 'A request with this Idempotency-Key is still processing.', 409);
            }

            try {
                $reservation = IdempotencyKey::create([
                    'user_id' => $user->id,
                    'key' => $idempotencyKey,
                    'operation' => 'sms.purchase',
                ]);
            } catch (QueryException) {
                // Lost the race to insert the unique (user,key): another request
                // reserved it first. Replay if it finished, else say in-progress.
                $existing = IdempotencyKey::where('user_id', $user->id)->where('key', $idempotencyKey)->first();

                return $existing?->order_id !== null
                    ? response()->json($existing->response, $existing->response_code)
                    : $this->fail('IN_PROGRESS', 'A request with this Idempotency-Key is still processing.', 409);
            }
        }

        try {
            $order = $this->orders->purchaseCheapest($user, $canonical, $data['country']);
        } catch (InsufficientBalanceException) {
            $reservation?->delete();

            return $this->fail('INSUFFICIENT_BALANCE', 'Insufficient reseller balance.', 402);
        } catch (NoProviderAvailableException) {
            $reservation?->delete();

            return $this->fail('SERVICE_UNAVAILABLE', 'This service is temporarily unavailable for the selected country. If your wallet was charged, it was already refunded.', 409);
        } catch (Throwable $e) {
            report($e);
            $reservation?->delete();

            return $this->fail('PURCHASE_FAILED', 'The purchase could not be completed. If your wallet was charged, it was already refunded.', 502);
        }

        $payload = ['success' => true, 'data' => $this->orderResource($order)];

        $reservation?->update([
            'order_id' => $order->id,
            'response' => $payload,
            'response_code' => 201,
        ]);

        return response()->json($payload, 201);
    }

    /** GET /orders/{order} — current status (refreshed from the provider). */
    public function show(Request $request, Order $order): JsonResponse
    {
        $this->assertOwned($request, $order);

        return $this->ok($this->orderResource($this->refresh($order)));
    }

    /** GET /orders/{order}/messages — the received code(s) for this order only. */
    public function messages(Request $request, Order $order): JsonResponse
    {
        $this->assertOwned($request, $order);
        $order = $this->refresh($order);

        $messages = $order->code
            ? [['code' => $order->code, 'text' => $order->full_code, 'received_at' => $order->updated_at?->toISOString()]]
            : [];

        return $this->ok([
            'order_id' => $order->id,
            'status' => $order->status->value,
            'messages' => $messages,
        ]);
    }

    /** POST /orders/{order}/cancel — cancel + auto-refund via the existing engine. */
    public function cancel(Request $request, Order $order): JsonResponse
    {
        $this->assertOwned($request, $order);

        try {
            $order = $this->orders->cancelOrder($order, 'Cancelled via API by reseller.');
        } catch (Throwable $e) {
            report($e);

            return $this->fail('CANCEL_FAILED', 'This order could not be cancelled.', 409);
        }

        return $this->ok($this->orderResource($order));
    }

    // ---- helpers -----------------------------------------------------------

    private function resolveService(string $value): ?CanonicalService
    {
        return ctype_digit($value)
            ? CanonicalService::find((int) $value)
            : CanonicalService::where('slug', $value)->first();
    }

    /** 404 (not 403) on someone else's order, so key holders can't probe for order existence. */
    private function assertOwned(Request $request, Order $order): void
    {
        abort_if($order->user_id !== $request->user()->id, response()->json([
            'success' => false,
            'error' => ['code' => 'NOT_FOUND', 'message' => 'Order not found.'],
        ], 404));
    }

    /** A provider poll that must never turn a read into a 500 if the upstream hiccups. */
    private function refresh(Order $order): Order
    {
        try {
            return $this->orders->checkOrderStatus($order);
        } catch (Throwable $e) {
            report($e);

            return $order->fresh() ?? $order;
        }
    }

    /**
     * The public shape of an order. Deliberately curated, never the raw model:
     * no `provider` column (masking), no cost/profit (our margin), no internal ids.
     *
     * @return array<string, mixed>
     */
    private function orderResource(Order $order): array
    {
        $order->loadMissing(['service.canonicalService', 'country']);

        return [
            'id' => $order->id,
            'status' => $order->status->value,
            'phone_number' => $order->phone_number,
            'service' => $order->service?->canonicalService?->name ?? $order->service?->name,
            'country' => $order->country?->name,
            'price_ngn' => $this->ngn((float) $order->user_price),
            'code' => $order->code,
            'expires_at' => $order->expires_at?->toISOString(),
            'created_at' => $order->created_at?->toISOString(),
        ];
    }

    /** @return array<string, mixed> */
    private function serviceStub(CanonicalService $canonical): array
    {
        return ['id' => $canonical->id, 'slug' => $canonical->slug, 'name' => $canonical->name];
    }

    private function ngn(float $usd): float
    {
        return round($this->pricing->convertUsdToNgn($usd), 2);
    }
}
