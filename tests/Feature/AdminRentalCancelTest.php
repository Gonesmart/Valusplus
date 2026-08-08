<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Country;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Admin cancel: same OrderService::cancelOrder() path as the customer
 * self-cancel, but with neither of its guards — no 3-minute wait, no
 * hourly cap — and audit-logged since it acts on another user's order/wallet.
 */
class AdminRentalCancelTest extends TestCase
{
    use RefreshDatabase;

    private Service $service;

    private Country $country;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = Service::create(['name' => 'WhatsApp', 'provider' => 'smspool', 'provider_service_code' => '5']);
        $this->country = Country::create([
            'name' => 'United States',
            'iso_code' => 'US',
            'provider' => 'smspool',
            'provider_country_code' => '1',
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
    }

    private function makePendingOrder(User $user, \DateTimeInterface $createdAt): Order
    {
        $order = Order::create([
            'user_id' => $user->id,
            'provider' => 'smspool',
            'provider_order_id' => 'ord_'.uniqid(),
            'service_id' => $this->service->id,
            'country_id' => $this->country->id,
            'phone_number' => '15551234567',
            'cost' => 1.00,
            'user_price' => 1.50,
            'profit' => 0.50,
            'status' => OrderStatus::Pending,
            'expires_at' => now()->addMinutes(10),
            'refund_pending' => false,
            'refund_processed' => false,
            'provider_refunded' => false,
        ]);

        $order->timestamps = false;
        $order->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();
        $order->timestamps = true;

        return $order->fresh();
    }

    public function test_admin_cancel_works_at_one_minute(): void
    {
        $customer = User::factory()->create(['balance' => 8.50]);
        $order = $this->makePendingOrder($customer, now()->subMinute());

        Http::fake([
            'api.smspool.net/cancel/sms' => Http::response(['success' => 1, 'message' => 'Order cancelled']),
        ]);

        $this->actingAs($this->admin())->post(route('admin.rentals.cancel', $order))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame('10.0000', $customer->fresh()->balance);
    }

    public function test_admin_cancel_ignores_the_hourly_limit(): void
    {
        $customer = User::factory()->create(['balance' => 100]);
        $admin = $this->admin();

        Http::fake([
            'api.smspool.net/cancel/sms' => Http::response(['success' => 1, 'message' => 'Order cancelled']),
        ]);

        // 4 admin cancellations in a row — the customer self-cancel cap of 3
        // per hour must not apply here.
        for ($i = 0; $i < 4; $i++) {
            $order = $this->makePendingOrder($customer, now()->subMinute());
            $this->actingAs($admin)->post(route('admin.rentals.cancel', $order))
                ->assertSessionHas('status');
            $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        }
    }

    public function test_admin_cancel_writes_an_audit_log_entry(): void
    {
        $customer = User::factory()->create(['balance' => 8.50]);
        $admin = $this->admin();
        $order = $this->makePendingOrder($customer, now()->subMinute());

        Http::fake([
            'api.smspool.net/cancel/sms' => Http::response(['success' => 1, 'message' => 'Order cancelled']),
        ]);

        $this->actingAs($admin)->post(route('admin.rentals.cancel', $order));

        $log = AuditLog::where('user_id', $admin->id)->where('action', 'order.cancelled')->sole();
        $this->assertSame("Order #{$order->id}", $log->subject);
    }
}
