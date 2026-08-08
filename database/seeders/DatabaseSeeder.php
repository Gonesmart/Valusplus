<?php

namespace Database\Seeders;

use App\Enums\DepositMethod;
use App\Enums\DepositStatus;
use App\Enums\TransactionType;
use App\Models\Country;
use App\Models\Service;
use App\Models\ServicePricing;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

// DEMO DATA ONLY, never run against production. Creates a funded test
// account and services with invented prices that appear real and buyable
// on the storefront. Only the settings rows are production-appropriate.
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->seedSettings();
        $this->seedCatalog();

        $user = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'email_verified_at' => now(),
            'balance' => 50,
        ]);

        User::factory()->create([
            'name' => 'Admin',
            'email' => 'ahamefulagoodness36@gmail.com',
            'email_verified_at' => now(),
            'role' => \App\Enums\UserRole::Admin,
            'balance' => 0,
        ]);

        $this->seedWalletHistory($user);
        $this->seedDemoOrders($user);
    }

    /**
     * A spread of terminal orders so the admin profit/loss report shows real
     * numbers: completed (positive spread), expired (we ate the cost → negative
     * profit), and provider-refunded (net zero). Mirrors what OrderService
     * records in production.
     */
    private function seedDemoOrders(User $user): void
    {
        $wa = Service::where('provider', 'smspool')->where('provider_service_code', 'whatsapp')->first();
        $tg = Service::where('provider', 'getatext')->where('provider_service_code', 'telegram')->first();
        $us = Country::where('provider', 'smspool')->where('iso_code', 'US')->first();
        $usGat = Country::where('provider', 'getatext')->first();

        $make = function (Service $s, Country $c, string $status, float $cost, float $userPrice, float $profit, bool $providerRefunded = false) use ($user) {
            $user->orders()->create([
                'provider' => $s->provider,
                'provider_order_id' => 'SEED-'.strtoupper(bin2hex(random_bytes(4))),
                'service_id' => $s->id,
                'country_id' => $c->id,
                'phone_number' => '+1'.random_int(2000000000, 9999999999),
                'cost' => $cost,
                'user_price' => $userPrice,
                'profit' => $profit,
                'status' => $status,
                'code' => $status === 'completed' ? (string) random_int(100000, 999999) : null,
                'expires_at' => now()->subMinutes(random_int(5, 120)),
                'refund_processed' => in_array($status, ['expired', 'refunded', 'cancelled'], true),
                'provider_refunded' => $providerRefunded,
                'provider_refund_amount' => $providerRefunded ? $cost : null,
            ]);
        };

        // 8 completed (profit = user_price - cost)
        for ($i = 0; $i < 8; $i++) {
            $make($wa, $us, 'completed', 0.35, 0.4375, 0.0875);
        }
        // 3 completed on Get A Text
        for ($i = 0; $i < 3; $i++) {
            $make($tg, $usGat, 'completed', 0.23, 0.2875, 0.0575);
        }
        // 2 expired, we ate the cost → negative profit
        for ($i = 0; $i < 2; $i++) {
            $make($wa, $us, 'expired', 0.35, 0.4375, -0.35);
        }
        // 1 provider-refunded, net zero
        $make($wa, $us, 'refunded', 0.35, 0.4375, 0, providerRefunded: true);
    }

    /**
     * One completed deposit + its matching ledger entry so the Deposit and
     * Transaction History pages show populated data on first view (demo only).
     */
    private function seedWalletHistory(User $user): void
    {
        $rate = 1428; // usd_ngn_rate * (1 + buffer): 1400 * 1.02

        $user->deposits()->create([
            'gateway' => 'transactpay',
            'gateway_reference' => 'DEMO-'.strtoupper(bin2hex(random_bytes(4))),
            'amount_ngn' => 50 * $rate,
            'fee_ngn' => 0,
            'net_amount_ngn' => 50 * $rate,
            'rate_applied' => $rate,
            'amount_usd' => 50,
            'method' => DepositMethod::Card,
            'status' => DepositStatus::Completed,
        ]);

        $user->transactions()->create([
            'type' => TransactionType::Deposit,
            'amount' => 50,
            'balance_before' => 0,
            'balance_after' => 50,
            'description' => 'Wallet funding via TransactPay',
        ]);
    }

    private function seedSettings(): void
    {
        Setting::set('site_name', 'SmartSaints');
        Setting::set('usd_ngn_rate', '1400');
        Setting::set('usd_ngn_buffer_percent', '2');
        Setting::set('default_markup_percentage', '25');
        Setting::set('provider_max_price_buffer_percent', '25');
    }

    private function seedCatalog(): void
    {
        // provider_country_code is SMSPool's own internal country ID (per their
        // country/retrieve_all shape), not a dialing code, NANP countries like
        // US/Canada share "+1" and would collide on the unique constraint otherwise.
        $smspoolCountries = [
            ['name' => 'United States', 'iso_code' => 'US', 'code' => '1'],
            ['name' => 'United Kingdom', 'iso_code' => 'GB', 'code' => '2'],
            ['name' => 'Canada', 'iso_code' => 'CA', 'code' => '3'],
            ['name' => 'Nigeria', 'iso_code' => 'NG', 'code' => '4'],
        ];

        $countries = collect($smspoolCountries)->map(fn (array $c) => Country::create([
            'name' => $c['name'],
            'iso_code' => $c['iso_code'],
            'provider' => 'smspool',
            'provider_country_code' => $c['code'],
        ]));

        $usGetAText = Country::create([
            'name' => 'United States',
            'iso_code' => 'US',
            'provider' => 'getatext',
            'provider_country_code' => 'US',
        ]);

        $services = [
            ['name' => 'WhatsApp', 'code' => 'whatsapp', 'cost' => 0.35],
            ['name' => 'Telegram', 'code' => 'telegram', 'cost' => 0.20],
            ['name' => 'Google / Gmail', 'code' => 'google', 'cost' => 0.45],
            ['name' => 'Facebook', 'code' => 'facebook', 'cost' => 0.30],
            ['name' => 'Instagram', 'code' => 'instagram', 'cost' => 0.30],
            ['name' => 'TikTok', 'code' => 'tiktok', 'cost' => 0.25],
        ];

        foreach ($services as $svc) {
            $smspoolService = Service::create([
                'name' => $svc['name'],
                'provider' => 'smspool',
                'provider_service_code' => $svc['code'],
            ]);

            foreach ($countries as $country) {
                $this->pricing($smspoolService, $country, $svc['cost']);
            }

            $getatextService = Service::create([
                'name' => $svc['name'],
                'provider' => 'getatext',
                'provider_service_code' => $svc['code'],
            ]);

            $this->pricing($getatextService, $usGetAText, round($svc['cost'] * 1.15, 4));
        }
    }

    private function pricing(Service $service, Country $country, float $cost): void
    {
        $markup = 25;

        ServicePricing::create([
            'service_id' => $service->id,
            'country_id' => $country->id,
            'cost' => $cost,
            'user_price' => round($cost * (1 + $markup / 100), 4),
        ]);
    }
}
