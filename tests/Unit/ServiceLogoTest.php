<?php

namespace Tests\Unit;

use App\Support\ServiceLogo;
use PHPUnit\Framework\TestCase;

class ServiceLogoTest extends TestCase
{
    public function test_guesses_domains_for_brand_names(): void
    {
        $this->assertSame('airbnb.com', ServiceLogo::domain('Airbnb'));
        $this->assertSame('amazon.com', ServiceLogo::domain('Amazon / Amazon Web Services'));
        $this->assertSame('google.com', ServiceLogo::domain('Google,youtube,Gmail'));
        $this->assertSame('facebook.com', ServiceLogo::domain('Facebook / Meta Viewpoints'));
        $this->assertSame('battle.net', ServiceLogo::domain('Battle.net / Blizzard'));
    }

    public function test_skips_non_brand_names(): void
    {
        $this->assertNull(ServiceLogo::domain('208'));
        $this->assertNull(ServiceLogo::domain('703'));
        $this->assertNull(ServiceLogo::domain('Any other'));
        $this->assertNull(ServiceLogo::domain(''));
        $this->assertNull(ServiceLogo::url('208'));
    }

    public function test_url_points_at_a_logo_service(): void
    {
        $this->assertSame('https://icons.duckduckgo.com/ip3/discord.com.ico', ServiceLogo::url('Discord'));
    }
}
