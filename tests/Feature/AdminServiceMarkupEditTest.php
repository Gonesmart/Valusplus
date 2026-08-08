<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Country;
use App\Models\Service;
use App\Models\ServicePricing;
use App\Models\Setting;
use App\Models\User;
use App\Services\PricingCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The per-service pricing edit form's single markup box — "25%" (percent)
 * or "500" (flat naira), the same syntax the bulk action accepts. Covers
 * the real HTTP route end to end, not just PricingCalculator::parseMarkupInput()
 * in isolation, since the validation closure and controller wiring are what
 * could actually break here.
 */
class AdminServiceMarkupEditTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
    }

    private function makePricingRow(float $cost): ServicePricing
    {
        $service = Service::create(['name' => 'WhatsApp', 'provider' => 'hero', 'provider_service_code' => 'wa', 'is_active' => true]);
        $country = Country::create(['name' => 'United States', 'iso_code' => 'US', 'provider' => 'hero', 'provider_country_code' => '1']);

        return ServicePricing::create([
            'service_id' => $service->id,
            'country_id' => $country->id,
            'cost' => $cost,
            'user_price' => $cost,
        ]);
    }

    public function test_percent_syntax_persists_percent_type_and_price(): void
    {
        $pricing = $this->makePricingRow(cost: 0.60);

        $this->actingAs($this->admin())
            ->put(route('admin.services.update', $pricing->service_id), [
                'is_active' => '1',
                'markup' => [$pricing->id => '25%'],
            ])
            ->assertRedirect();

        $pricing->refresh();
        $this->assertSame('percent', $pricing->markup_type);
        $this->assertSame(25.0, (float) $pricing->markup_value);
        $this->assertSame(0.75, (float) $pricing->user_price);
    }

    public function test_flat_syntax_persists_flat_type_and_price(): void
    {
        Setting::set('usd_ngn_rate', '1400');
        Setting::set('usd_ngn_buffer_percent', '2');

        $pricing = $this->makePricingRow(cost: 1.00);

        $this->actingAs($this->admin())
            ->put(route('admin.services.update', $pricing->service_id), [
                'is_active' => '1',
                'markup' => [$pricing->id => '500'],
            ])
            ->assertRedirect();

        $pricing->refresh();
        $calculator = $this->app->make(PricingCalculator::class);

        $this->assertSame('flat', $pricing->markup_type);
        $this->assertSame(500.0, (float) $pricing->markup_value);
        $this->assertSame($calculator->calculateUserPriceFlat(1.00, 500.0), (float) $pricing->user_price);
    }

    public function test_blank_markup_falls_back_to_the_global_default_and_percent_type(): void
    {
        Setting::set('default_markup_percentage', '30');

        $pricing = $this->makePricingRow(cost: 1.00);

        $this->actingAs($this->admin())
            ->put(route('admin.services.update', $pricing->service_id), [
                'is_active' => '1',
                'markup' => [$pricing->id => ''],
            ])
            ->assertRedirect();

        $pricing->refresh();
        $this->assertNull($pricing->markup_value);
        $this->assertSame('percent', $pricing->markup_type);
        $this->assertSame(1.30, (float) $pricing->user_price);
    }

    public function test_invalid_markup_input_is_rejected_and_never_saved(): void
    {
        $pricing = $this->makePricingRow(cost: 1.00);

        $this->actingAs($this->admin())
            ->put(route('admin.services.update', $pricing->service_id), [
                'is_active' => '1',
                'markup' => [$pricing->id => 'not-a-number'],
            ])
            ->assertSessionHasErrors("markup.{$pricing->id}");

        $this->assertNull($pricing->fresh()->markup_value);
    }

    /**
     * Two pricing rows on one service; a model event forces a DB-level
     * failure on the SECOND row's save() — simulating the kind of failure
     * parseMarkupInput() can't catch upfront (e.g. a constraint violation).
     * Proves the whole loop runs in one transaction: the first row's
     * already-applied change must roll back too, not just the second row
     * fail to apply.
     */
    public function test_failure_partway_through_update_leaves_every_row_unchanged(): void
    {
        $service = Service::create(['name' => 'WhatsApp', 'provider' => 'hero', 'provider_service_code' => 'wa', 'is_active' => true]);
        $us = Country::create(['name' => 'United States', 'iso_code' => 'US', 'provider' => 'hero', 'provider_country_code' => '1']);
        $gb = Country::create(['name' => 'United Kingdom', 'iso_code' => 'GB', 'provider' => 'hero', 'provider_country_code' => '44']);

        $first = ServicePricing::create([
            'service_id' => $service->id,
            'country_id' => $us->id,
            'cost' => 1.00,
            'user_price' => 1.00,
        ]);

        $second = ServicePricing::create([
            'service_id' => $service->id,
            'country_id' => $gb->id,
            'cost' => 2.00,
            'user_price' => 2.00,
        ]);

        ServicePricing::saving(function (ServicePricing $model) use ($second) {
            if ($model->id === $second->id) {
                throw new \RuntimeException('Simulated mid-loop failure');
            }
        });

        try {
            $this->actingAs($this->admin())
                ->put(route('admin.services.update', $service), [
                    'is_active' => '1',
                    'markup' => [
                        $first->id => '25%',
                        $second->id => '30%',
                    ],
                ])
                ->assertStatus(500);
        } finally {
            ServicePricing::flushEventListeners();
        }

        $this->assertNull($first->fresh()->markup_value);
        $this->assertSame(1.00, (float) $first->fresh()->user_price);
        $this->assertNull($second->fresh()->markup_value);
        $this->assertSame(2.00, (float) $second->fresh()->user_price);
    }
}
