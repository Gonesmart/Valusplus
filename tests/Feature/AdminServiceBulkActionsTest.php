<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Country;
use App\Models\Service;
use App\Models\ServicePricing;
use App\Models\Setting;
use App\Models\User;
use App\Services\PricingCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Bulk activate/deactivate/markup for the admin Services & Pricing page.
 * Money-safety requirements under test: confirm never mutates, apply
 * re-resolves the selection independently (never trusts a stale count/ID
 * list), markup validation rejects non-positive values, every apply writes
 * an AuditLog row, and — the most important one — bulk-computed user_price
 * can never silently diverge from PricingCalculator::calculateUserPrice(),
 * proven by calling that same method in the assertion rather than hardcoding
 * an expected number.
 */
class AdminServiceBulkActionsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
    }

    /** @return array{0: Service, 1: ServicePricing[]} */
    private function makeServiceWithCountries(string $code, int $countryCount, bool $active = false): array
    {
        $service = Service::create(['name' => "Service {$code}", 'provider' => 'hero', 'provider_service_code' => $code, 'is_active' => $active]);
        $rows = [];

        for ($i = 1; $i <= $countryCount; $i++) {
            $country = Country::firstOrCreate(
                ['provider' => 'hero', 'provider_country_code' => (string) $i],
                ['name' => "Country {$i}", 'iso_code' => 'C'.$i],
            );
            $rows[] = ServicePricing::create([
                'service_id' => $service->id, 'country_id' => $country->id,
                'cost' => 0.10 + ($i * 0.01), 'user_price' => 0.15,
            ]);
        }

        return [$service, $rows];
    }

    public function test_confirm_never_mutates_and_shows_the_correct_count(): void
    {
        [$s1] = $this->makeServiceWithCountries('a', 1);
        [$s2] = $this->makeServiceWithCountries('b', 1);

        $html = $this->actingAs($this->admin())
            ->post(route('admin.services.bulk.confirm'), [
                'action' => 'activate',
                'select_mode' => 'page',
                'service_ids' => [$s1->id, $s2->id],
            ])
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('2', $html);
        $this->assertFalse($s1->fresh()->is_active);
        $this->assertFalse($s2->fresh()->is_active);
    }

    public function test_apply_activates_selected_services_and_audit_logs(): void
    {
        [$s1] = $this->makeServiceWithCountries('a', 1);
        [$s2] = $this->makeServiceWithCountries('b', 1);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.services.bulk.apply'), [
                'action' => 'activate',
                'select_mode' => 'page',
                'service_ids' => [$s1->id, $s2->id],
            ])
            ->assertRedirect(route('admin.services.index'));

        $this->assertTrue($s1->fresh()->is_active);
        $this->assertTrue($s2->fresh()->is_active);

        $log = AuditLog::where('action', 'service.bulk_activated')->sole();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertStringContainsString('2', $log->subject);
    }

    public function test_apply_with_all_filtered_reresolves_the_query_rather_than_trusting_a_stale_list(): void
    {
        [$s1] = $this->makeServiceWithCountries('a', 1);
        [$s2] = $this->makeServiceWithCountries('b', 1);
        // Created AFTER the "selection" would have been computed on a hypothetical
        // confirm page — proves apply() re-runs the filter fresh, not off stale IDs.
        [$s3] = $this->makeServiceWithCountries('c', 1);

        $this->actingAs($this->admin())
            ->post(route('admin.services.bulk.apply'), [
                'action' => 'activate',
                'select_mode' => 'all_filtered',
                'provider' => 'hero',
            ])
            ->assertRedirect();

        $this->assertTrue($s1->fresh()->is_active);
        $this->assertTrue($s2->fresh()->is_active);
        $this->assertTrue($s3->fresh()->is_active);
    }

    /**
     * The most important test in this file: bulk-computed user_price must be
     * mechanically derived from PricingCalculator::calculateUserPrice() — the
     * assertion calls that same method rather than hardcoding an expected
     * number, so a future change to the pricing formula can't silently create
     * a gap between bulk and single-edit without this test catching it.
     */
    public function test_bulk_markup_user_price_matches_pricing_calculator_exactly(): void
    {
        [$service, $rows] = $this->makeServiceWithCountries('a', 3, active: true);
        $percent = 37.5;

        $this->actingAs($this->admin())
            ->post(route('admin.services.bulk.apply'), [
                'action' => 'markup',
                // Trailing '%' is required — a bare "37.5" now means a flat
                // ₦37.5 margin, not 37.5%. See parseMarkupInput().
                'markup_percent' => "{$percent}%",
                'select_mode' => 'page',
                'service_ids' => [$service->id],
            ])
            ->assertRedirect();

        $calculator = $this->app->make(PricingCalculator::class);

        foreach ($rows as $row) {
            $row->refresh();
            $this->assertSame((float) $percent, (float) $row->markup_value);
            $this->assertSame('percent', $row->markup_type);
            $expected = $calculator->calculateUserPrice((float) $row->cost, $percent);
            $this->assertSame($expected, (float) $row->user_price);
        }
    }

    /**
     * Regression: the audit action string was built as "service.bulk_{$action}d"
     * — reads fine for activate/deactivate ("activated"/"deactivated") but
     * produced the wrong word "service.bulk_markupd" for the markup case. Caught
     * by actually running a real bulk markup apply and reading the resulting row
     * rather than only asserting pricing math.
     */
    public function test_bulk_markup_writes_a_correctly_named_audit_log_entry(): void
    {
        [$service] = $this->makeServiceWithCountries('a', 2, active: true);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.services.bulk.apply'), [
                'action' => 'markup',
                'markup_percent' => '42%',
                'select_mode' => 'page',
                'service_ids' => [$service->id],
            ])
            ->assertRedirect();

        $log = AuditLog::where('action', 'service.bulk_markup_updated')->sole();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertStringContainsString('1 service(s)', $log->subject);
        $this->assertStringContainsString('42%', $log->subject);
        $this->assertStringContainsString('2 pricing row(s)', $log->subject);
    }

    public function test_bulk_markup_updates_every_pricing_row_across_all_countries_for_each_selected_service(): void
    {
        [$service, $rows] = $this->makeServiceWithCountries('big', 10, active: true);

        $this->actingAs($this->admin())
            ->post(route('admin.services.bulk.apply'), [
                'action' => 'markup',
                'markup_percent' => '20%',
                'select_mode' => 'page',
                'service_ids' => [$service->id],
            ])
            ->assertRedirect();

        $this->assertCount(10, $rows);
        foreach ($rows as $row) {
            $this->assertSame(20.0, (float) $row->refresh()->markup_value);
        }
    }

    public function test_bulk_markup_writes_percent_type_to_every_matching_row(): void
    {
        [$service, $rows] = $this->makeServiceWithCountries('pct', 3, active: true);

        $this->actingAs($this->admin())
            ->post(route('admin.services.bulk.apply'), [
                'action' => 'markup',
                'markup_percent' => '25%',
                'select_mode' => 'page',
                'service_ids' => [$service->id],
            ])
            ->assertRedirect();

        foreach ($rows as $row) {
            $row->refresh();
            $this->assertSame('percent', $row->markup_type);
            $this->assertSame(25.0, (float) $row->markup_value);
        }
    }

    public function test_bulk_markup_writes_flat_type_to_every_matching_row(): void
    {
        Setting::set('usd_ngn_rate', '1400');
        Setting::set('usd_ngn_buffer_percent', '2');

        [$service, $rows] = $this->makeServiceWithCountries('flat', 3, active: true);

        $this->actingAs($this->admin())
            ->post(route('admin.services.bulk.apply'), [
                'action' => 'markup',
                'markup_percent' => '500',
                'select_mode' => 'page',
                'service_ids' => [$service->id],
            ])
            ->assertRedirect();

        $calculator = $this->app->make(PricingCalculator::class);

        foreach ($rows as $row) {
            $row->refresh();
            $this->assertSame('flat', $row->markup_type);
            $this->assertSame(500.0, (float) $row->markup_value);
            $expected = $calculator->calculateUserPriceFlat((float) $row->cost, 500.0);
            $this->assertSame($expected, (float) $row->user_price);
        }
    }

    /** @return iterable<string, array{0: mixed}> */
    public static function invalidMarkupProvider(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-5];
        yield 'non-numeric' => ['abc'];
    }

    #[DataProvider('invalidMarkupProvider')]
    public function test_bulk_markup_rejects_non_positive_or_non_numeric_values(mixed $badValue): void
    {
        [$service] = $this->makeServiceWithCountries('a', 1);

        $this->actingAs($this->admin())
            ->post(route('admin.services.bulk.apply'), [
                'action' => 'markup',
                'markup_percent' => $badValue,
                'select_mode' => 'page',
                'service_ids' => [$service->id],
            ])
            ->assertSessionHasErrors('markup_percent');
    }

    /**
     * A chunk failing mid-run (simulated via a model event, since
     * parseMarkupInput() can't be used to force a DB-level failure) must
     * surface as an ERROR flash, never the plain success `status` flash, and
     * must write a distinctly-named audit action — never
     * `service.bulk_markup_updated`, which would misrepresent a partial
     * failure as a clean apply.
     */
    public function test_bulk_markup_partial_failure_flashes_an_error_and_audit_logs_distinctly(): void
    {
        [$service, $rows] = $this->makeServiceWithCountries('fail', 3, active: true);
        $admin = $this->admin();

        $failingId = $rows[1]->id;
        ServicePricing::saving(function (ServicePricing $model) use ($failingId) {
            if ($model->id === $failingId) {
                throw new \RuntimeException('Simulated mid-chunk failure');
            }
        });

        try {
            $response = $this->actingAs($admin)
                ->post(route('admin.services.bulk.apply'), [
                    'action' => 'markup',
                    'markup_percent' => '25%',
                    'select_mode' => 'page',
                    'service_ids' => [$service->id],
                ])
                ->assertRedirect(route('admin.services.index'));
        } finally {
            ServicePricing::flushEventListeners();
        }

        $response->assertSessionHas('error');
        $response->assertSessionMissing('status');

        $this->assertSame(0, AuditLog::where('action', 'service.bulk_markup_updated')->count());
        $log = AuditLog::where('action', 'service.bulk_markup_partial_failure')->sole();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertStringContainsString('re-run this bulk action', $log->subject);
    }

    public function test_apply_requires_admin(): void
    {
        [$service] = $this->makeServiceWithCountries('a', 1);
        $customer = User::factory()->create(['role' => UserRole::User, 'email_verified_at' => now()]);

        $this->actingAs($customer)
            ->post(route('admin.services.bulk.apply'), [
                'action' => 'activate',
                'select_mode' => 'page',
                'service_ids' => [$service->id],
            ])
            ->assertForbidden();

        $this->assertFalse($service->fresh()->is_active);
    }
}
