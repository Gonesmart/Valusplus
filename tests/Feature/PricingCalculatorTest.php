<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\Service;
use App\Models\ServicePricing;
use App\Models\Setting;
use App\Services\PricingCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PricingCalculatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_price_falls_back_to_global_default_markup(): void
    {
        Setting::set('default_markup_percentage', '20');

        $pricing = $this->makePricing(cost: 1.00, markupValue: null);

        $calculator = new PricingCalculator;

        $this->assertSame(20.0, $calculator->resolveMarkupPercentage($pricing));
        $this->assertSame(1.20, $calculator->userPriceFor($pricing));
    }

    public function test_per_service_markup_override_wins_over_global_default(): void
    {
        Setting::set('default_markup_percentage', '20');

        $pricing = $this->makePricing(cost: 1.00, markupValue: 50.00);

        $calculator = new PricingCalculator;

        $this->assertSame(50.0, $calculator->resolveMarkupPercentage($pricing));
        $this->assertSame(1.50, $calculator->userPriceFor($pricing));
    }

    public function test_ngn_conversion_applies_stored_rate_and_buffer(): void
    {
        Setting::set('usd_ngn_rate', '1500');
        Setting::set('usd_ngn_buffer_percent', '2');

        $calculator = new PricingCalculator;

        // 1500 * 1.02 = 1530 effective rate
        $this->assertSame(1530.0, $calculator->effectiveUsdNgnRate());
        $this->assertSame(1530.0, $calculator->convertUsdToNgn(1.00));
    }

    // Guard on the 70,345 live rows: a $0.60 cost at a 25% override must
    // still give $0.75 — the percent formula/path is untouched by adding
    // flat markup alongside it.
    public function test_percent_markup_regression_unchanged_by_flat_support(): void
    {
        $pricing = $this->makePricing(cost: 0.60, markupValue: 25.00);

        $calculator = new PricingCalculator;

        $this->assertSame(0.75, $calculator->userPriceFor($pricing));
    }

    // Proves the migration's 'percent' default is load-bearing: a row that
    // never had markup_type set (exactly what every pre-migration row looks
    // like) must price identically to a row that explicitly says 'percent'.
    public function test_untouched_pricing_row_prices_identically_under_the_percent_default(): void
    {
        $pricing = $this->makePricing(cost: 0.60, markupValue: 25.00)->fresh();

        $this->assertSame('percent', $pricing->markup_type);

        $calculator = new PricingCalculator;

        $this->assertSame(0.75, $calculator->userPriceFor($pricing));
    }

    public function test_flat_markup_converts_naira_to_usd_at_the_effective_rate(): void
    {
        Setting::set('usd_ngn_rate', '1400');
        Setting::set('usd_ngn_buffer_percent', '2');

        $calculator = new PricingCalculator;

        // effective rate = 1400 * 1.02 = 1428; 500 / 1428 = 0.3501 (4dp).
        $this->assertSame(1428.0, $calculator->effectiveUsdNgnRate());
        $this->assertSame(1.3501, $calculator->calculateUserPriceFlat(1.00, 500));
    }

    // Fails if the flat conversion is ever baked in at edit time instead of
    // computed live — the SAME ₦500 input must price differently once the
    // admin-set rate changes.
    public function test_flat_markup_shifts_in_usd_when_the_rate_changes(): void
    {
        Setting::set('usd_ngn_rate', '1400');
        Setting::set('usd_ngn_buffer_percent', '2');

        $calculator = new PricingCalculator;
        $atOriginalRate = $calculator->calculateUserPriceFlat(1.00, 500);

        Setting::set('usd_ngn_rate', '1000');
        Setting::set('usd_ngn_buffer_percent', '0');
        $atNewRate = $calculator->calculateUserPriceFlat(1.00, 500);

        $this->assertSame(1.3501, $atOriginalRate);
        $this->assertSame(1.5, $atNewRate);
        $this->assertNotSame($atOriginalRate, $atNewRate);
    }

    // Fails if trailing-'%' detection breaks and "25%"/"25" collapse to the
    // same interpretation — they must parse to different types/values and
    // therefore price a service differently.
    public function test_percent_and_flat_syntax_parse_and_price_differently(): void
    {
        Setting::set('usd_ngn_rate', '1400');
        Setting::set('usd_ngn_buffer_percent', '2');

        $calculator = new PricingCalculator;

        $percent = $calculator->parseMarkupInput('25%');
        $flat = $calculator->parseMarkupInput('25');

        $this->assertSame(['value' => 25.0, 'type' => 'percent'], $percent);
        $this->assertSame(['value' => 25.0, 'type' => 'flat'], $flat);

        $percentPrice = $calculator->calculateUserPriceForMarkup(0.60, $percent);
        $flatPrice = $calculator->calculateUserPriceForMarkup(0.60, $flat);

        $this->assertNotSame($percentPrice, $flatPrice);
    }

    public function test_blank_markup_input_means_use_the_global_default(): void
    {
        $calculator = new PricingCalculator;

        $this->assertNull($calculator->parseMarkupInput(''));
        $this->assertNull($calculator->parseMarkupInput('   '));
        $this->assertNull($calculator->parseMarkupInput(null));
    }

    /** @return iterable<string, array{0: string}> */
    public static function invalidMarkupInputProvider(): iterable
    {
        yield 'flat zero' => ['0'];
        yield 'flat negative' => ['-500'];
        yield 'percent negative' => ['-5%'];
        yield 'non-numeric' => ['abc'];
        yield 'flat over ceiling' => ['100001'];
        yield 'percent over ceiling' => ['1001%'];
    }

    #[DataProvider('invalidMarkupInputProvider')]
    public function test_parse_markup_input_rejects_invalid_values(string $badValue): void
    {
        $calculator = new PricingCalculator;

        $this->expectException(InvalidArgumentException::class);
        $calculator->parseMarkupInput($badValue);
    }

    // The overflow bug this guards against: markup_value was decimal(5,2)
    // (max 999.99) but flat had no upper bound at all, so a perfectly
    // ordinary "1000" reached the DB and threw a bare SQLSTATE[22003]. The
    // ceiling must reject just past it while still accepting the ceiling
    // value itself, now safely inside the widened decimal(10,2) column.
    public function test_parse_markup_input_accepts_the_flat_ceiling_value(): void
    {
        $calculator = new PricingCalculator;

        $this->assertSame(['value' => 100000.0, 'type' => 'flat'], $calculator->parseMarkupInput('100000'));
    }

    public function test_parse_markup_input_accepts_the_percent_ceiling_value(): void
    {
        $calculator = new PricingCalculator;

        $this->assertSame(['value' => 1000.0, 'type' => 'percent'], $calculator->parseMarkupInput('1000%'));
    }

    private function makePricing(float $cost, ?float $markupValue): ServicePricing
    {
        $service = Service::create([
            'name' => 'WhatsApp',
            'provider' => 'smspool',
            'provider_service_code' => 'wa',
        ]);

        $country = Country::create([
            'name' => 'United States',
            'iso_code' => 'US',
            'provider' => 'smspool',
            'provider_country_code' => '1',
        ]);

        return ServicePricing::create([
            'service_id' => $service->id,
            'country_id' => $country->id,
            'cost' => $cost,
            'user_price' => $cost,
            'markup_value' => $markupValue,
        ]);
    }
}
