<?php

namespace Tests\Feature;

use App\Enums\DepositMethod;
use App\Enums\DepositStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * History sidebar badges behave like an inbox: they count rows created since
 * the section was last opened, so opening it clears the badge.
 */
class SidebarBadgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_deposit_badge_shows_then_clears_after_visiting_deposit_history(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->deposits()->create([
            'gateway' => 'transactpay', 'gateway_reference' => 'BADGE1',
            'amount_ngn' => 14280, 'fee_ngn' => 0, 'net_amount_ngn' => 14280,
            'rate_applied' => 1428, 'amount_usd' => 10,
            'method' => DepositMethod::Card, 'status' => DepositStatus::Completed,
        ]);

        // The deposits badge (sidebar-count bg-rose-500) is present at first.
        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('sidebar-count bg-rose-500', false);

        // Opening Deposit History stamps the section as seen...
        $this->actingAs($user)->get(route('deposits.index'))->assertOk();
        $this->assertNotNull($user->fresh()->section_seen_at['deposits'] ?? null);

        // ...so the badge is gone on the next render (nothing new since).
        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('sidebar-count bg-rose-500', false);
    }
}
