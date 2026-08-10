<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\ApiKey;
use App\Models\CanonicalService;
use App\Models\Country;
use App\Models\Order;
use App\Models\Service;
use App\Models\ServicePricing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Public SMS reseller API (v1): key auth, scopes, wallet-backed purchase with
 * idempotency, OTP retrieval, cancellation, and cross-reseller isolation. The
 * provider HTTP layer is faked (smspool) so no test ever hits a real provider.
 */
class SmsApiTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<int,string> $scopes @return array{0:User,1:string} */
    private function reseller(float $balance = 100, array $scopes = ApiKey::SCOPES): array
    {
        $user = User::factory()->create(['balance' => $balance]);
        [, $secret] = ApiKey::issue($user, 'test key', $scopes);

        return [$user, $secret];
    }

    private function auth(string $secret): self
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$secret, 'Accept' => 'application/json']);
    }

    private function purchasableCanonical(): CanonicalService
    {
        $canonical = CanonicalService::create(['name' => 'WhatsApp', 'slug' => 'whatsapp', 'is_active' => true]);
        $country = Country::create([
            'name' => 'United States', 'iso_code' => 'US',
            'provider' => 'smspool', 'provider_country_code' => '1', 'is_active' => true,
        ]);
        $service = Service::create([
            'name' => 'WhatsApp', 'canonical_service_id' => $canonical->id,
            'provider' => 'smspool', 'provider_service_code' => 'wa', 'is_active' => true,
        ]);
        ServicePricing::create(['service_id' => $service->id, 'country_id' => $country->id, 'cost' => 0.30, 'user_price' => 0.50]);

        return $canonical;
    }

    private function fakeSmspoolPurchase(): void
    {
        Http::fake(['api.smspool.net/purchase/sms' => Http::response([
            'success' => 1, 'number' => 15551234567, 'phonenumber' => '15551234567',
            'order_id' => 555, 'expires_in' => 600, 'cost' => 0.30, 'message' => 'ok',
        ])]);
    }

    // ---- auth --------------------------------------------------------------

    public function test_missing_key_is_rejected(): void
    {
        $this->getJson('/api/v1/sms/services')->assertStatus(401)
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_invalid_key_is_rejected(): void
    {
        $this->auth('vp_live_not_a_real_key')->getJson('/api/v1/sms/services')->assertStatus(401);
    }

    public function test_revoked_key_is_rejected(): void
    {
        [$user, $secret] = $this->reseller();
        $user->apiKeys()->first()->update(['revoked_at' => now()]);

        $this->auth($secret)->getJson('/api/v1/sms/services')->assertStatus(401);
    }

    public function test_valid_key_can_read_services_and_balance(): void
    {
        [, $secret] = $this->reseller(balance: 5);

        $this->auth($secret)->getJson('/api/v1/sms/services')->assertOk()->assertJsonPath('success', true);
        $this->auth($secret)->getJson('/api/v1/sms/balance')->assertOk()->assertJsonPath('data.currency', 'NGN');
    }

    public function test_scope_is_enforced(): void
    {
        [, $secret] = $this->reseller(scopes: ['sms:read']); // no purchase scope
        $this->purchasableCanonical();

        $this->auth($secret)->postJson('/api/v1/sms/orders', ['service' => 'whatsapp', 'country' => 'United States'])
            ->assertStatus(403)->assertJsonPath('error.code', 'FORBIDDEN_SCOPE');
    }

    // ---- purchase ----------------------------------------------------------

    public function test_purchase_debits_wallet_and_returns_a_number(): void
    {
        [$user, $secret] = $this->reseller(balance: 100);
        $this->purchasableCanonical();
        Http::preventStrayRequests();
        $this->fakeSmspoolPurchase();

        $response = $this->auth($secret)->postJson('/api/v1/sms/orders', ['service' => 'whatsapp', 'country' => 'United States'])
            ->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', OrderStatus::Pending->value);

        $this->assertNotEmpty($response->json('data.phone_number'));
        $this->assertSame(1, Order::where('user_id', $user->id)->count());
        // 0.50 USD user_price debited from a 100 balance.
        $this->assertSame('99.5000', (string) $user->fresh()->balance);
    }

    public function test_purchase_with_insufficient_balance_returns_402(): void
    {
        [, $secret] = $this->reseller(balance: 0);
        $this->purchasableCanonical();
        Http::preventStrayRequests();

        $this->auth($secret)->postJson('/api/v1/sms/orders', ['service' => 'whatsapp', 'country' => 'United States'])
            ->assertStatus(402)->assertJsonPath('error.code', 'INSUFFICIENT_BALANCE');
    }

    public function test_idempotency_key_prevents_a_second_charge(): void
    {
        [$user, $secret] = $this->reseller(balance: 100);
        $this->purchasableCanonical();
        Http::preventStrayRequests();
        $this->fakeSmspoolPurchase();

        $headers = ['Idempotency-Key' => 'abc-123'];
        $first = $this->auth($secret)->withHeaders($headers)->postJson('/api/v1/sms/orders', ['service' => 'whatsapp', 'country' => 'United States'])->assertStatus(201);
        $second = $this->auth($secret)->withHeaders($headers)->postJson('/api/v1/sms/orders', ['service' => 'whatsapp', 'country' => 'United States'])->assertStatus(201);

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, Order::where('user_id', $user->id)->count());
        $this->assertSame('99.5000', (string) $user->fresh()->balance);
    }

    // ---- order access ------------------------------------------------------

    public function test_owner_can_read_order_and_messages(): void
    {
        [$user, $secret] = $this->reseller(balance: 100);
        $this->purchasableCanonical();
        Http::preventStrayRequests();
        $this->fakeSmspoolPurchase();

        $orderId = $this->auth($secret)->postJson('/api/v1/sms/orders', ['service' => 'whatsapp', 'country' => 'United States'])->json('data.id');

        $this->auth($secret)->getJson("/api/v1/sms/orders/{$orderId}")->assertOk()->assertJsonPath('data.id', $orderId);
        $this->auth($secret)->getJson("/api/v1/sms/orders/{$orderId}/messages")->assertOk()
            ->assertJsonPath('data.order_id', $orderId)
            ->assertJsonPath('data.messages', []);
    }

    public function test_a_reseller_cannot_access_another_resellers_order(): void
    {
        [$owner] = $this->reseller();
        $canonical = $this->purchasableCanonical();
        $service = $canonical->services()->first();
        $order = Order::create([
            'user_id' => $owner->id, 'provider' => 'smspool', 'provider_order_id' => 'x1',
            'service_id' => $service->id, 'country_id' => $service->pricing()->first()->country_id,
            'phone_number' => '15551230000', 'cost' => 0.3, 'user_price' => 0.5, 'profit' => 0.2,
            'status' => OrderStatus::Pending,
        ]);

        [, $otherSecret] = $this->reseller();

        $this->auth($otherSecret)->getJson("/api/v1/sms/orders/{$order->id}")->assertStatus(404);
        $this->auth($otherSecret)->getJson("/api/v1/sms/orders/{$order->id}/messages")->assertStatus(404);
    }

    public function test_owner_can_cancel_and_is_refunded(): void
    {
        [$user, $secret] = $this->reseller(balance: 100);
        $this->purchasableCanonical();
        Http::preventStrayRequests();
        $this->fakeSmspoolPurchase();

        $orderId = $this->auth($secret)->postJson('/api/v1/sms/orders', ['service' => 'whatsapp', 'country' => 'United States'])->json('data.id');
        $this->assertSame('99.5000', (string) $user->fresh()->balance);

        $this->auth($secret)->postJson("/api/v1/sms/orders/{$orderId}/cancel")->assertOk();

        // Refunded in full: back to the starting balance.
        $this->assertSame('100.0000', (string) $user->fresh()->balance);
        $this->assertSame(OrderStatus::Cancelled, Order::find($orderId)->status);
    }
}
