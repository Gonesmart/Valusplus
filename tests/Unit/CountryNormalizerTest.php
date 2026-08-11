<?php

namespace Tests\Unit;

use App\Support\CountryNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CountryNormalizerTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1: ?string, 2: string}> */
    public static function canonicalProvider(): iterable
    {
        yield 'US name' => ['US', null, 'United States'];
        yield 'USA name' => ['USA', null, 'United States'];
        yield 'united states lower' => ['united states', null, 'United States'];
        yield 'US by code' => ['Anything', 'US', 'United States'];
        yield 'UK name' => ['UK', null, 'United Kingdom'];
        yield 'GB name' => ['GB', null, 'United Kingdom'];
        yield 'GB by code' => ['Britain', 'GB', 'United Kingdom'];
        yield 'unrelated passes through' => ['Turkey', 'TR', 'Turkey'];
        yield 'trims unknown' => ['  Nigeria  ', null, 'Nigeria'];
    }

    #[DataProvider('canonicalProvider')]
    public function test_canonical(string $name, ?string $code, string $expected): void
    {
        $this->assertSame($expected, CountryNormalizer::canonical($name, $code));
    }

    public function test_aliases_fold_us_variants(): void
    {
        $aliases = CountryNormalizer::aliases('United States');
        $this->assertContains('us', $aliases);
        $this->assertContains('usa', $aliases);
        $this->assertContains('united states', $aliases);
    }

    public function test_aliases_for_unknown_country_is_just_itself(): void
    {
        $this->assertSame(['turkey'], CountryNormalizer::aliases('Turkey'));
    }

    public function test_codes_for_uk(): void
    {
        $this->assertSame(['GB', 'UK'], CountryNormalizer::codes('United Kingdom'));
        $this->assertSame([], CountryNormalizer::codes('Turkey'));
    }
}
