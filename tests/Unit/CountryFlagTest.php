<?php

namespace Tests\Unit;

use App\Support\CountryFlag;
use PHPUnit\Framework\TestCase;

class CountryFlagTest extends TestCase
{
    public function test_derives_iso2_from_codes(): void
    {
        $this->assertSame('VG', CountryFlag::iso2('VG'));
        $this->assertSame('ES', CountryFlag::iso2('ES-XCI'));
        $this->assertSame('GB', CountryFlag::iso2('UK'));
    }

    public function test_falls_back_to_country_name_when_code_is_unusable(): void
    {
        $this->assertSame('US', CountryFlag::iso2(null, 'United States'));
        $this->assertSame('GB', CountryFlag::iso2('', 'United Kingdom'));
        $this->assertNull(CountryFlag::iso2('USA', 'Nowhere Land'));
    }

    public function test_builds_a_flag_url(): void
    {
        $this->assertSame('https://flagcdn.com/w40/bg.png', CountryFlag::url('BG'));
        $this->assertNull(CountryFlag::url(null, 'Nowhere Land'));
    }
}
