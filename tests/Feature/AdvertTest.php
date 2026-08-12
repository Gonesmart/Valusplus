<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Setting;
use App\Models\User;
use App\Support\Advert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The admin-managed promo banner on Buy a Number: editable copy + button and an
 * on/off toggle that controls whether customers see it.
 */
class AdvertTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
    }

    public function test_admin_can_open_the_advert_page(): void
    {
        $this->actingAs($this->admin())->get(route('admin.advert.edit'))->assertOk()->assertSee('Advert');
    }

    public function test_admin_can_save_and_toggle_the_advert(): void
    {
        $this->actingAs($this->admin())->put(route('admin.advert.update'), [
            'advert_enabled' => '1',
            'advert_heading' => 'BE YOUR OWN BOSS',
            'advert_body' => 'We build it for you.',
            'advert_button_text' => 'GET STARTED',
            'advert_button_url' => 'https://example.com/start',
        ])->assertRedirect(route('admin.advert.edit'));

        $this->assertTrue(Advert::enabled());
        $this->assertSame('BE YOUR OWN BOSS', Advert::heading());
        $this->assertSame('GET STARTED', Advert::buttonText());
        $this->assertSame('https://example.com/start', Advert::buttonUrl());
    }

    public function test_blank_fields_fall_back_to_defaults(): void
    {
        Setting::set('advert_enabled', '1');

        $this->assertSame(Advert::DEFAULT_HEADING, Advert::heading());
        $this->assertSame(Advert::DEFAULT_BODY, Advert::body());
        $this->assertSame(Advert::DEFAULT_BUTTON_TEXT, Advert::buttonText());
    }

    public function test_banner_shows_on_buy_a_number_only_when_enabled(): void
    {
        $user = User::factory()->create();

        Setting::set('advert_enabled', '1');
        Setting::set('advert_heading', 'START YOUR OWN SMS RESELLING BUSINESS');
        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('START YOUR OWN SMS RESELLING BUSINESS');

        Setting::set('advert_enabled', '0');
        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertDontSee('START YOUR OWN SMS RESELLING BUSINESS');
    }

    public function test_non_admin_cannot_update_the_advert(): void
    {
        $this->actingAs(User::factory()->create())
            ->put(route('admin.advert.update'), ['advert_enabled' => '1'])
            ->assertForbidden();

        $this->assertFalse(Advert::enabled());
    }
}
