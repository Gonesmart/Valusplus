<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Country;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Server-side enforcement of the customer self-cancel rules (5-minute wait,
 * 3-per-rolling-hour cap, ownership), the Blade button only mirrors these,
 * it never enforces them, so every rule is exercised at the HTTP layer here.
 */
class OrderControllerCancelTest extends TestCase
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

    private function fakeProviderCancel(): void
    {
        Http::fake([
            'api.smspool.net/cancel/sms' => Http::response(['success' => 1, 'message' => 'Order cancelled']),
        ]);
    }

    public function test_cancelling_at_four_minutes_is_refused(): void
    {
        // Under the 5-minute wait, still too early.
        $user = User::factory()->create(['balance' => 8.50]);
        $order = $this->makePendingOrder($user, now()->subMinutes(4));

        $this->actingAs($user)->post(route('orders.cancel', $order))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
    }

    public function test_cancelling_after_five_minutes_is_allowed_and_sets_flags(): void
    {
        $user = User::factory()->create(['balance' => 8.50]);
        $order = $this->makePendingOrder($user, now()->subMinutes(6));
        $this->fakeProviderCancel();

        $this->actingAs($user)->post(route('orders.cancel', $order))
            ->assertRedirect()
            ->assertSessionHas('status');

        $fresh = $order->fresh();
        $this->assertSame(OrderStatus::Cancelled, $fresh->status);
        $this->assertSame('10.0000', $user->fresh()->balance);       // refunded in full
        $this->assertTrue($fresh->user_cancelled);                    // customer pressed cancel
        $this->assertTrue($fresh->provider_cancelled);                // provider took the number back
        $this->assertTrue($fresh->refund_processed);
    }

    public function test_cannot_cancel_once_a_code_has_arrived(): void
    {
        $user = User::factory()->create(['balance' => 8.50]);
        $order = $this->makePendingOrder($user, now()->subMinutes(6));
        $order->update(['code' => '123456']);

        $this->actingAs($user)->post(route('orders.cancel', $order))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
    }

    public function test_a_fourth_cancellation_within_an_hour_is_refused(): void
    {
        $user = User::factory()->create(['balance' => 100]);
        $this->fakeProviderCancel();

        for ($i = 0; $i < 3; $i++) {
            $order = $this->makePendingOrder($user, now()->subMinutes(6));
            $this->actingAs($user)->post(route('orders.cancel', $order))->assertSessionHas('status');
        }

        $fourth = $this->makePendingOrder($user, now()->subMinutes(6));
        $this->actingAs($user)->post(route('orders.cancel', $fourth))
            ->assertSessionHas('error');

        $this->assertSame(OrderStatus::Pending, $fourth->fresh()->status);
    }

    /**
     * Real time travel past the window, not a rewritten column, this is the
     * regression test for the updated_at bug: cancelled_at is set once, by
     * cancelOrder()/refundOrder(), when each of the 3 prior orders actually
     * gets cancelled. Nothing here touches the DB directly to fake the
     * window passing, so this only passes if cancelled_at genuinely reflects
     * "when the cancellation happened," not "when the row was last written."
     */
    public function test_the_same_user_succeeds_after_the_hourly_window_passes(): void
    {
        $user = User::factory()->create(['balance' => 100]);
        $this->fakeProviderCancel();

        for ($i = 0; $i < 3; $i++) {
            $order = $this->makePendingOrder($user, now()->subMinutes(6));
            $this->actingAs($user)->post(route('orders.cancel', $order))->assertSessionHas('status');
        }

        $this->travel(61)->minutes();

        $fourth = $this->makePendingOrder($user, now()->subMinutes(6));
        $this->actingAs($user)->post(route('orders.cancel', $fourth))
            ->assertSessionHas('status');

        $this->assertSame(OrderStatus::Cancelled, $fourth->fresh()->status);

        $this->travelBack();
    }

    /**
     * Direct regression for the reviewed bug: a later, unrelated write to an
     * already-cancelled order (anything that bumps updated_at, an admin
     * edit, a backfill, a stray touch()) must NOT re-arm the hourly limit.
     * Three orders were genuinely cancelled two days ago (cancelled_at is
     * old) but each row was touched again just now (updated_at is fresh).
     * If the limit ever regresses to querying on updated_at, this fails.
     */
    public function test_stale_updated_at_on_an_old_cancellation_does_not_count_toward_the_limit(): void
    {
        $user = User::factory()->create(['balance' => 100]);
        $this->fakeProviderCancel();

        for ($i = 0; $i < 3; $i++) {
            $order = $this->makePendingOrder($user, now()->subDays(2)->subMinutes(4));
            $this->actingAs($user)->post(route('orders.cancel', $order))->assertSessionHas('status');

            $order->refresh();
            $order->timestamps = false;
            $order->forceFill(['cancelled_at' => now()->subDays(2)])->save();
            $order->timestamps = true;
            $order->touch(); // bumps updated_at to right now; cancelled_at stays old
        }

        $fourth = $this->makePendingOrder($user, now()->subMinutes(6));
        $this->actingAs($user)->post(route('orders.cancel', $fourth))
            ->assertSessionHas('status');

        $this->assertSame(OrderStatus::Cancelled, $fourth->fresh()->status);
    }

    public function test_show_page_offers_a_countdown_button_before_five_minutes(): void
    {
        $user = User::factory()->create(['balance' => 8.50]);
        $order = $this->makePendingOrder($user, now()->subMinutes(1));

        $this->actingAs($user)->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('data-cancel-at', false)          // JS enables it at the 5-min mark
            ->assertSee('Cancel available in');
    }

    public function test_show_page_offers_an_enabled_cancel_after_five_minutes(): void
    {
        $user = User::factory()->create(['balance' => 8.50]);
        $order = $this->makePendingOrder($user, now()->subMinutes(6));

        $this->actingAs($user)->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Cancel this order');
    }

    public function test_another_users_order_cannot_be_cancelled(): void
    {
        $owner = User::factory()->create(['balance' => 8.50]);
        $intruder = User::factory()->create();
        $order = $this->makePendingOrder($owner, now()->subMinutes(6));

        $this->actingAs($intruder)->post(route('orders.cancel', $order))->assertForbidden();

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
    }
}
