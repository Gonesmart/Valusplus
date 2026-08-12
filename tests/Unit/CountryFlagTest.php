<?php

namespace Tests\Unit;

use App\Support\CountryFlag;
use PHPUnit\Framework\TestCase;

class CountryFlagTest extends TestCase
{
    public function test_resolves_a_flag_from_a_country_name(): void
    {
        $this->assertSame('https://flagcdn.com/w40/af.png', CountryFlag::url(null, 'Afghanistan'));
        $this->assertSame('https://flagcdn.com/w40/ng.png', CountryFlag::url(null, 'Nigeria'));
        $this->assertSame('https://flagcdn.com/w40/gb.png', CountryFlag::url(null, 'United Kingdom'));
    }

    public function test_resolves_common_name_aliases(): void
    {
        $this->assertSame('RU', CountryFlag::iso2(null, 'Russian Federation'));
        $this->assertSame('KR', CountryFlag::iso2(null, 'South Korea'));
        $this->assertSame('US', CountryFlag::iso2(null, 'USA'));
        $this->assertSame('CI', CountryFlag::iso2(null, "Cote d'Ivoire"));
    }

    public function test_prefers_a_clean_two_letter_code(): void
    {
        $this->assertSame('AD', CountryFlag::iso2('AD', 'AD'));
        $this->assertSame('ES', CountryFlag::iso2('ES-XCI'));
        $this->assertSame('GB', CountryFlag::iso2('UK'));
    }

    public function test_returns_null_for_a_region_or_unknown(): void
    {
        $this->assertNull(CountryFlag::url(null, 'Europe'));
        $this->assertNull(CountryFlag::url(null, 'All destinations'));
        $this->assertNull(CountryFlag::iso2(null, ''));
    }
}
