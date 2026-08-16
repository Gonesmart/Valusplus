<?php

namespace Tests\Feature;

use App\Support\Notifications;
use App\Support\ProviderBalanceAlert;
use App\Models\User;
use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The out-of-funds provider alert: flagged the moment a provider can't fund a
 * sale (NO_MONEY/NO_BALANCE), cleared on the next sale. No threshold, it only
 * fires at empty. Surfaced in the admin notification bell.
 */
class ProviderBalanceAlertTest extends TestCase
{
    use RefreshDatabase;

    public function test_flag_and_clear_lifecycle(): void
    {
        $this->assertSame([], ProviderBalanceAlert::flagged());

        ProviderBalanceAlert::flagEmpty('hero');
        $flagged = ProviderBalanceAlert::flagged();
        $this->assertCount(1, $flagged);
        $this->assertSame('hero', $flagged[0]['provider']);

        ProviderBalanceAlert::clear('hero');
        $this->assertSame([], ProviderBalanceAlert::flagged());
    }

    public function test_empty_provider_appears_in_the_admin_bell(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
        ProviderBalanceAlert::flagEmpty('hero');

        $feed = Notifications::for($admin);

        $keys = array_column($feed['items'], 'key');
        $this->assertContains('provider-empty-hero', $keys);
    }
}
