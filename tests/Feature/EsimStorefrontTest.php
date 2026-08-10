<?php

namespace Tests\Feature;

use App\Enums\EsimOrderStatus;
use App\Models\EsimOrder;
use App\Models\EsimPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Customer-facing eSIM storefront: the feature flag gate, catalogue, buy flow
 * (through the real eSIM Go adapter with Http::fake), ownership on My eSIMs, and
 * provider masking (no upstream name ever reaches the page).
 */
class EsimStorefrontTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config([
            'esim.feature_enabled' => true,
            'esim.esim_go.enabled' => true,
            'esim.esim_access.enabled' => true,
        ]);
    }

    private function activePlan(): EsimPlan
    {
        return EsimPlan::create([
            'provider' => 'esim_go',
            'provider_plan_code' => 'go_us_1gb',
            'name' => 'United States 1GB 7 Days',
            'country_name' => 'United States',
            'data_amount_bytes' => 1_000_000_000,
            'duration_days' => 7,
            'provider_cost' => 2.00,
            'customer_price' => 3.00,
            'is_active' => true,
        ]);
    }

    public function test_storefront_is_hidden_when_feature_is_off(): void
    {
        config(['esim.feature_enabled' => false]);

        $this->actingAs(User::factory()->create())
            ->get(route('esim.index'))
            ->assertNotFound();
    }

    public function test_catalogue_lists_active_plans_without_leaking_provider(): void
    {
        $this->activePlan();
        EsimPlan::create([
            'provider' => 'esim_go', 'provider_plan_code' => 'go_hidden',
            'name' => 'Hidden Draft', 'provider_cost' => 1, 'customer_price' => 2, 'is_active' => false,
        ]);

        $response = $this->actingAs(User::factory()->create())->get(route('esim.index'));

        $response->assertOk()
            ->assertSee('United States 1GB 7 Days')
            ->assertDontSee('Hidden Draft')       // inactive hidden
            ->assertDontSee('esim_go')            // provider key never leaks
            ->assertDontSee('eSIM Go');           // real name never leaks
    }

    public function test_buy_provisions_an_esim_and_debits_wallet(): void
    {
        Http::fake([
            '*/orders' => Http::response(['orderReference' => 'ORD-1', 'esims' => [['iccid' => '8944000000000000999']]]),
            '*/esims/assignments*' => Http::response(['assignments' => [[
                'iccid' => '8944000000000000999', 'matchingId' => 'M-1', 'smdpAddress' => 'smdp.test', 'state' => 'released',
            ]]]),
        ]);

        $user = User::factory()->create(['balance' => 10.00]);
        $plan = $this->activePlan();

        $this->actingAs($user)
            ->post(route('esim.buy', $plan))
            ->assertRedirect();

        $order = EsimOrder::first();
        $this->assertNotNull($order);
        $this->assertSame(EsimOrderStatus::Completed, $order->status);
        $this->assertEqualsWithDelta(7.00, (float) $user->fresh()->balance, 0.0001);

        // Order detail shows install data, not a provider name.
        $this->actingAs($user)->get(route('esim.orders.show', $order))
            ->assertOk()
            ->assertSee('8944000000000000999')
            ->assertDontSee('eSIM Go');
    }

    public function test_a_user_cannot_view_another_users_esim(): void
    {
        $owner = User::factory()->create();
        $order = EsimOrder::create([
            'user_id' => $owner->id, 'provider' => 'esim_go', 'transaction_id' => 'tx_owner',
            'esim_plan_id' => $this->activePlan()->id, 'amount_paid' => 3, 'provider_cost' => 2,
            'profit' => 1, 'status' => EsimOrderStatus::Completed,
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('esim.orders.show', $order))
            ->assertNotFound();
    }

    public function test_insufficient_balance_shows_a_friendly_error(): void
    {
        // eSIM Access plan: validate is a no-op, so no provider call precedes
        // the balance check (preventStrayRequests guarantees it).
        $plan = EsimPlan::create([
            'provider' => 'esim_access', 'provider_plan_code' => 'ac_poor',
            'name' => 'Broke Plan', 'provider_cost' => 2, 'customer_price' => 3, 'is_active' => true,
        ]);

        $this->actingAs(User::factory()->create(['balance' => 0.50]))
            ->post(route('esim.buy', $plan))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(0, EsimOrder::count());
    }
}
