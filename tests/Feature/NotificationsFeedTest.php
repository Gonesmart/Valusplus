<?php

namespace Tests\Feature;

use App\Enums\DepositStatus;
use App\Enums\OrderStatus;
use App\Enums\TransactionType;
use App\Enums\UserRole;
use App\Models\Country;
use App\Models\Deposit;
use App\Models\Service;
use App\Models\User;
use App\Support\Notifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationsFeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_customer_has_no_notifications(): void
    {
        $feed = Notifications::for(User::factory()->create());

        $this->assertSame(0, $feed['count']);
        $this->assertSame([], $feed['items']);
    }

    public function test_customer_sees_a_code_received_notification(): void
    {
        $user = User::factory()->create();
        $service = Service::create(['name' => 'WhatsApp', 'provider' => 'smspool', 'provider_service_code' => 'whatsapp']);
        $country = Country::create(['name' => 'United States', 'iso_code' => 'US', 'provider' => 'smspool', 'provider_country_code' => '1']);
        $user->orders()->create([
            'provider' => 'smspool',
            'provider_order_id' => 'X1',
            'service_id' => $service->id,
            'country_id' => $country->id,
            'phone_number' => '+15550001111',
            'cost' => 0.3,
            'user_price' => 0.4,
            'profit' => 0.1,
            'status' => OrderStatus::Completed,
            'code' => '123456',
            'expires_at' => now()->addMinutes(10),
        ]);

        $feed = Notifications::for($user);

        $this->assertGreaterThan(0, $feed['count']);
        $this->assertSame('Code received', $feed['items'][0]['title']);
        $this->assertStringContainsString('123456', $feed['items'][0]['sub']);
    }

    public function test_bell_renders_the_feed_in_the_dashboard(): void
    {
        $user = User::factory()->create();
        $user->transactions()->create([
            'type' => TransactionType::Deposit,
            'amount' => 10,
            'balance_before' => 0,
            'balance_after' => 10,
            'description' => 'test',
        ]);
        $user->deposits()->create([
            'gateway' => 'transactpay',
            'gateway_reference' => 'R1',
            'amount_ngn' => 14280,
            'fee_ngn' => 0,
            'net_amount_ngn' => 14280,
            'rate_applied' => 1428,
            'amount_usd' => 10,
            'method' => \App\Enums\DepositMethod::Card,
            'status' => DepositStatus::Completed,
        ]);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Wallet funded');
    }

    public function test_mark_all_as_read_clears_the_count(): void
    {
        $user = User::factory()->create();
        $user->deposits()->create([
            'gateway' => 'transactpay',
            'gateway_reference' => 'MR1',
            'amount_ngn' => 14280,
            'fee_ngn' => 0,
            'net_amount_ngn' => 14280,
            'rate_applied' => 1428,
            'amount_usd' => 10,
            'method' => \App\Enums\DepositMethod::Card,
            'status' => DepositStatus::Completed,
        ]);

        $this->assertGreaterThan(0, Notifications::for($user)['count']);

        $this->actingAs($user)->post(route('account.notifications.read'))->assertRedirect();

        $this->assertNotNull($user->fresh()->notifications_read_at);
        // The feed only shows unread items, so marking all read empties it.
        $feed = Notifications::for($user->fresh());
        $this->assertSame(0, $feed['count']);
        $this->assertEmpty($feed['items']);
    }

    public function test_reading_one_notification_removes_only_that_one(): void
    {
        $user = User::factory()->create();
        $ids = [];
        foreach (['A', 'B'] as $ref) {
            $ids[] = $user->deposits()->create([
                'gateway' => 'transactpay',
                'gateway_reference' => 'ONE'.$ref,
                'amount_ngn' => 14280,
                'fee_ngn' => 0,
                'net_amount_ngn' => 14280,
                'rate_applied' => 1428,
                'amount_usd' => 10,
                'method' => \App\Enums\DepositMethod::Card,
                'status' => DepositStatus::Completed,
            ])->id;
        }

        $this->assertSame(2, Notifications::for($user)['count']);

        $key = 'deposit-'.$ids[0];
        $this->actingAs($user)->postJson(route('account.notifications.read'), ['key' => $key])->assertOk();

        $feed = Notifications::for($user->fresh());
        $this->assertSame(1, $feed['count']);
        $this->assertFalse(collect($feed['items'])->contains('key', $key));
    }

    public function test_admin_sees_pending_deposit_notification(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $customer = User::factory()->create();
        $customer->deposits()->create([
            'gateway' => 'transactpay',
            'gateway_reference' => 'P1',
            'amount_ngn' => 14280,
            'fee_ngn' => 0,
            'net_amount_ngn' => 14280,
            'rate_applied' => 1428,
            'amount_usd' => 10,
            'method' => \App\Enums\DepositMethod::BankTransfer,
            'status' => DepositStatus::Pending,
        ]);

        $feed = Notifications::for($admin);

        $this->assertGreaterThan(0, $feed['count']);
        $this->assertStringContainsString('awaiting verification', $feed['items'][0]['title']);
    }
}
