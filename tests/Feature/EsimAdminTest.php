<?php

namespace Tests\Feature;

use App\Enums\EsimOrderStatus;
use App\Enums\UserRole;
use App\Models\EsimOrder;
use App\Models\EsimPlan;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Admin eSIM screens: provider oversight (real names shown here only), plan
 * pricing/activation, order list, and the detached-sync trigger. Admin-only.
 */
class EsimAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['esim.esim_go.enabled' => false, 'esim.esim_access.enabled' => false]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
    }

    private function plan(array $overrides = []): EsimPlan
    {
        return EsimPlan::create(array_merge([
            'provider' => 'esim_go', 'provider_plan_code' => 'go_1', 'name' => 'US 1GB',
            'provider_cost' => 2.00, 'customer_price' => 2.00, 'is_active' => false,
        ], $overrides));
    }

    public function test_providers_page_shows_real_names_to_admin(): void
    {
        $this->actingAs($this->admin())->get(route('admin.esim.providers.index'))
            ->assertOk()
            ->assertSee('eSIM Access')   // adminLabel, admin-only surface
            ->assertSee('eSIM Go');
    }

    public function test_admin_can_activate_and_price_a_plan(): void
    {
        $plan = $this->plan();

        // Default markup drives the recompute.
        Setting::set('default_markup_percentage', '0');

        $this->actingAs($this->admin())
            ->put(route('admin.esim.plans.update', $plan), ['is_active' => '1', 'markup' => '50%'])
            ->assertRedirect();

        $plan->refresh();
        $this->assertTrue($plan->is_active);
        $this->assertSame('percent', $plan->markup_type);
        $this->assertEqualsWithDelta(3.00, (float) $plan->customer_price, 0.0001); // 2.00 + 50%
    }

    public function test_admin_can_bulk_activate_selected_plans_with_markup(): void
    {
        Setting::set('default_markup_percentage', '0');
        $a = $this->plan(['provider_plan_code' => 'go_a', 'provider_cost' => 2.00]);
        $b = $this->plan(['provider_plan_code' => 'go_b', 'provider_cost' => 4.00]);
        $untouched = $this->plan(['provider_plan_code' => 'go_c', 'provider_cost' => 9.00]);

        $this->actingAs($this->admin())
            ->post(route('admin.esim.plans.bulk'), [
                'plan_ids' => [$a->id, $b->id],
                'action' => 'activate',
                'markup' => '50%',
            ])->assertRedirect();

        // Selected plans activated + repriced; the unselected one is untouched.
        $this->assertTrue($a->fresh()->is_active);
        $this->assertTrue($b->fresh()->is_active);
        $this->assertFalse($untouched->fresh()->is_active);
        $this->assertEqualsWithDelta(3.00, (float) $a->fresh()->customer_price, 0.0001); // 2.00 +50%
        $this->assertEqualsWithDelta(6.00, (float) $b->fresh()->customer_price, 0.0001); // 4.00 +50%
    }

    public function test_bulk_select_all_matching_activates_the_whole_filtered_set(): void
    {
        // 3 eSIM Go + 1 eSIM Access, all inactive. Filtering to eSIM Go and
        // "select all matching" should activate exactly the 3 Go plans, across
        // pagination, without listing their ids.
        $this->plan(['provider' => 'esim_go', 'provider_plan_code' => 'go_1']);
        $this->plan(['provider' => 'esim_go', 'provider_plan_code' => 'go_2']);
        $this->plan(['provider' => 'esim_go', 'provider_plan_code' => 'go_3']);
        $access = $this->plan(['provider' => 'esim_access', 'provider_plan_code' => 'ac_1']);

        $this->actingAs($this->admin())
            ->post(route('admin.esim.plans.bulk'), [
                'select_all_matching' => '1',
                'provider' => 'esim_go',
                'action' => 'activate',
            ])->assertRedirect();

        $this->assertSame(3, EsimPlan::where('provider', 'esim_go')->where('is_active', true)->count());
        $this->assertFalse($access->fresh()->is_active); // outside the filter, untouched
    }

    public function test_bulk_with_no_selection_is_rejected(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.esim.plans.bulk'), ['action' => 'activate'])
            ->assertSessionHas('error');
    }

    public function test_bulk_deactivate_selected_plans(): void
    {
        $a = $this->plan(['provider_plan_code' => 'go_a', 'is_active' => true]);
        $b = $this->plan(['provider_plan_code' => 'go_b', 'is_active' => true]);

        $this->actingAs($this->admin())
            ->post(route('admin.esim.plans.bulk'), [
                'plan_ids' => [$a->id, $b->id],
                'action' => 'deactivate',
            ])->assertRedirect();

        $this->assertFalse($a->fresh()->is_active);
        $this->assertFalse($b->fresh()->is_active);
    }

    public function test_admin_orders_list_renders(): void
    {
        EsimOrder::create([
            'user_id' => User::factory()->create()->id, 'provider' => 'esim_go',
            'transaction_id' => 'tx1', 'esim_plan_id' => $this->plan()->id,
            'amount_paid' => 3, 'provider_cost' => 2, 'profit' => 1, 'status' => EsimOrderStatus::Completed,
        ]);

        $this->actingAs($this->admin())->get(route('admin.esim.orders.index'))
            ->assertOk()->assertSee('US 1GB');
    }

    public function test_sync_records_running_status(): void
    {
        // exec is skipped under tests; the controller still records intent.
        $this->actingAs($this->admin())
            ->post(route('admin.esim.providers.sync'), ['provider' => 'esim_access'])
            ->assertRedirect();

        $status = json_decode((string) Setting::get('esim_sync_status'), true);
        $this->assertSame('running', $status['state']);
    }

    public function test_esim_admin_is_admin_only(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::User]))
            ->get(route('admin.esim.plans.index'))
            ->assertRedirect(route('dashboard'));
    }
}
