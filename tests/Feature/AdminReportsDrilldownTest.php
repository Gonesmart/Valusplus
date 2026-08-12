<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Country;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The P&L per-provider drill-down (route: admin.reports.show), answers
 * "which orders ate cost, and did the provider actually keep the money?"
 * Admin-gated, same as the rest of /admin/reports.
 */
class AdminReportsDrilldownTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
    }

    private function makeOrder(
        User $user,
        string $provider,
        OrderStatus $status = OrderStatus::Completed,
        float $cost = 1.00,
    ): Order {
        $service = Service::firstOrCreate(
            ['provider' => $provider, 'provider_service_code' => 'svc'],
            ['name' => 'WhatsApp'],
        );
        $country = Country::firstOrCreate(
            ['provider' => $provider, 'provider_country_code' => 'c1'],
            ['name' => 'United States', 'iso_code' => 'US'],
        );

        return Order::create([
            'user_id' => $user->id,
            'provider' => $provider,
            'provider_order_id' => 'ord_'.uniqid(),
            'service_id' => $service->id,
            'country_id' => $country->id,
            'phone_number' => '15551234567',
            'cost' => $cost,
            'user_price' => $cost + 0.50,
            'profit' => 0.50,
            'status' => $status,
            'code' => $status === OrderStatus::Completed ? '123456' : null,
        ]);
    }

    /**
     * Distinct cost values (rendered as $X.XXXX in the cost column) are used
     * to identify which order's row is/isn't present, since the drill-down
     * deliberately doesn't render provider_order_id or phone_number, only
     * the columns the task specifies (date, service, country, cost, user
     * price, profit, status, provider_refunded, provider_cancelled).
     */
    public function test_drilldown_lists_only_that_providers_orders(): void
    {
        $user = User::factory()->create();
        $this->makeOrder($user, 'hero', cost: 1.11);
        $this->makeOrder($user, 'daisy', cost: 2.22);

        $this->actingAs($this->admin())->get(route('admin.reports.show', 'hero'))
            ->assertOk()
            ->assertSee('1.1100')
            ->assertDontSee('2.2200');
    }

    public function test_drilldown_requires_admin(): void
    {
        $this->get(route('admin.reports.show', 'hero'))->assertRedirect(route('login'));

        $customer = User::factory()->create(['role' => UserRole::User, 'email_verified_at' => now()]);
        $this->actingAs($customer)->get(route('admin.reports.show', 'hero'))->assertRedirect(route('dashboard'));
    }

    public function test_drilldown_404s_on_an_unknown_provider_key(): void
    {
        $this->actingAs($this->admin())->get(route('admin.reports.show', 'not-a-real-provider'))
            ->assertNotFound();
    }

    public function test_drilldown_filters_by_status(): void
    {
        $user = User::factory()->create();
        $this->makeOrder($user, 'hero', OrderStatus::Completed, cost: 1.11);
        $this->makeOrder($user, 'hero', OrderStatus::Cancelled, cost: 3.33);

        $this->actingAs($this->admin())
            ->get(route('admin.reports.show', 'hero').'?status=cancelled')
            ->assertOk()
            ->assertSee('3.3300')
            ->assertDontSee('1.1100');
    }

    public function test_drilldown_shows_provider_refunded_and_provider_cancelled_columns(): void
    {
        $user = User::factory()->create();
        $order = $this->makeOrder($user, 'hero', OrderStatus::Cancelled);
        $order->update(['provider_refunded' => true, 'provider_cancelled' => true, 'profit' => 0]);

        $this->actingAs($this->admin())->get(route('admin.reports.show', 'hero'))
            ->assertOk()
            ->assertSee('Provider Refunded')
            ->assertSee('Provider Cancelled');
    }
}
