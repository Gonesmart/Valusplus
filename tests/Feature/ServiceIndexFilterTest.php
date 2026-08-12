<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The customer-facing Services page status filter. "Active" must show only
 * active services (a regression once showed inactive rows under the Active
 * filter because a Stringable was compared to a string with ===).
 */
class ServiceIndexFilterTest extends TestCase
{
    use RefreshDatabase;

    private function seedServices(): void
    {
        Service::create(['name' => 'WhatsApp Live', 'provider' => 'smspool', 'provider_service_code' => 'wa', 'is_active' => true]);
        Service::create(['name' => 'Telegram Off', 'provider' => 'smspool', 'provider_service_code' => 'tg', 'is_active' => false]);
    }

    public function test_active_filter_shows_only_active_services(): void
    {
        $this->seedServices();

        $html = $this->actingAs(User::factory()->create())
            ->get(route('services.index', ['status' => 'active']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('WhatsApp Live', $html);
        $this->assertStringNotContainsString('Telegram Off', $html);
    }

    public function test_inactive_filter_shows_only_inactive_services(): void
    {
        $this->seedServices();

        $html = $this->actingAs(User::factory()->create())
            ->get(route('services.index', ['status' => 'inactive']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Telegram Off', $html);
        $this->assertStringNotContainsString('WhatsApp Live', $html);
    }

    public function test_no_filter_shows_both(): void
    {
        $this->seedServices();

        $html = $this->actingAs(User::factory()->create())
            ->get(route('services.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('WhatsApp Live', $html);
        $this->assertStringContainsString('Telegram Off', $html);
    }
}
