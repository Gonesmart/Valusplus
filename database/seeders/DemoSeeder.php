<?php

namespace Database\Seeders;

use App\Enums\DepositMethod;
use App\Enums\DepositStatus;
use App\Enums\OrderStatus;
use App\Enums\TransactionType;
use App\Enums\UserRole;
use App\Models\Country;
use App\Models\Service;
use App\Models\ServicePricing;
use App\Models\Setting;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * STAGING/DEMO-ONLY seeder for the client-review site — never production.
 *
 * Produces a clean, realistic spread (no admin adjustments, no giant numbers):
 * one admin + ~10 customers with varied balances, funding deposits, and orders
 * across every service and both providers in a
 * completed / pending / expired / cancelled / provider-refunded mix, so P&L,
 * Analytics, and Rentals all have shape. Every money move goes through
 * WalletService, so balances and the ledger stay consistent. Users and orders
 * are backdated across the last ~30 days so the Analytics revenue/profit trend
 * and user-growth charts render a curve.
 */
class DemoSeeder extends Seeder
{
    use WithoutModelEvents;

    /** usd_ngn_rate * (1 + buffer%) = 1400 * 1.02. */
    private const RATE = 1428;

    public function run(WalletService $wallet): void
    {
        if (app()->environment('production')) {
            throw new \RuntimeException('DemoSeeder is staging-only and must never run in production.');
        }

        $this->seedSettings();
        $this->seedCatalog();

        // Admin — zero balance, no adjustments ever.
        // forceCreate (not the factory) so this seeds on a --no-dev server where
        // Faker isn't installed. 'password' is hashed by the model's cast.
        //
        // Email is deliberately NOT admin@deraauth.com: that address hit the
        // TransactPay sandbox during an earlier bug (before a phone was
        // required), and TransactPay dedupes its customer record by email and
        // permanently keeps the FIRST order's mobile — so that email's sandbox
        // customer is now stuck with no mobile and Fund Wallet always fails for
        // it (see TransactPayService::createOrder's poisoned-customer check).
        // A never-used address avoids the same fate.
        User::forceCreate([
            'name' => 'Admin',
            'email' => 'admin@deraauth-demo.com',
            'password' => 'password',
            'phone' => '08031110000',
            'email_verified_at' => now(),
            'role' => UserRole::Admin,
            'balance' => 0,
        ]);

        $pricing = ServicePricing::with(['service', 'country'])->get();

        // 24-order cycle: 16 completed, 4 pending, 2 provider-refunded (net zero),
        // 1 expired + 1 cancelled (cost eaten). Keeps a full status spread AND a
        // real "cost eaten" figure while netting POSITIVE — most real failures are
        // provider-refunded, only a minority are cost we actually eat.
        $pattern = array_merge(
            array_fill(0, 8, OrderStatus::Completed->value),
            array_fill(0, 2, OrderStatus::Pending->value),
            [OrderStatus::Refunded->value, OrderStatus::Expired->value],
            array_fill(0, 8, OrderStatus::Completed->value),
            array_fill(0, 2, OrderStatus::Pending->value),
            [OrderStatus::Refunded->value, OrderStatus::Cancelled->value],
        );

        $demoUsers = [
            ['name' => 'Ada Obi',         'deposit' => 50,  'orders' => 8],
            ['name' => 'Tunde Bello',     'deposit' => 120, 'orders' => 12],
            ['name' => 'Chidi Eze',       'deposit' => 25,  'orders' => 5],
            ['name' => 'Ngozi Umeh',      'deposit' => 75,  'orders' => 9],
            ['name' => 'Emeka Okafor',    'deposit' => 15,  'orders' => 3],
            ['name' => 'Fatima Sani',     'deposit' => 90,  'orders' => 7],
            ['name' => 'Kunle Adeyemi',   'deposit' => 40,  'orders' => 6],
            ['name' => 'Blessing Ijeoma', 'deposit' => 60,  'orders' => 10],
            ['name' => 'Musa Ibrahim',    'deposit' => 30,  'orders' => 4],
            ['name' => 'Zainab Yusuf',    'deposit' => 100, 'orders' => 11],
        ];

        $orderSeq = 0;
        $patternIndex = 0;

        foreach ($demoUsers as $i => $spec) {
            $joined = now()->subDays(29 - $i * 2)->setTime(random_int(8, 20), random_int(0, 59));

            // deraauth-demo.com (not deraauth.com) — a domain never sent to the
            // TransactPay sandbox, so Fund Wallet works for every seeded user.
            // See the admin account's comment above for why this matters.
            $user = User::forceCreate([
                'name' => $spec['name'],
                'email' => 'demo'.($i + 1).'@deraauth-demo.com',
                'password' => 'password',
                'phone' => '0803'.str_pad((string) ($i + 1), 7, '0', STR_PAD_LEFT),
                'email_verified_at' => $joined,
                'role' => UserRole::User,
                'balance' => 0,
            ]);
            $this->backdate($user, $joined);

            // Completed funding deposit → balance + ledger via WalletService.
            $depUsd = (float) $spec['deposit'];
            $deposit = $user->deposits()->create([
                'gateway' => 'transactpay',
                'gateway_reference' => 'DEMO-'.strtoupper(bin2hex(random_bytes(4))),
                'amount_ngn' => $depUsd * self::RATE,
                'fee_ngn' => 0,
                'net_amount_ngn' => $depUsd * self::RATE,
                'rate_applied' => self::RATE,
                'amount_usd' => $depUsd,
                'method' => DepositMethod::BankTransfer,
                'status' => DepositStatus::Completed,
            ]);
            $this->backdate($deposit, $joined);
            $wallet->credit($user, $depUsd, TransactionType::Deposit, 'Wallet funding via TransactPay', $deposit);

            for ($o = 0; $o < $spec['orders']; $o++) {
                $status = $pattern[$patternIndex % count($pattern)];
                $patternIndex++;
                $priceRow = $pricing[$orderSeq % $pricing->count()];
                $orderSeq++;

                $this->makeOrder($wallet, $user, $priceRow, $status);
            }
        }

        // A few pending (unconfirmed) deposits → Deposits page "pending" + the
        // admin pending-deposit alert. Not credited (money hasn't landed).
        foreach (User::where('role', UserRole::User->value)->inRandomOrder()->limit(3)->get() as $pu) {
            $amt = (float) [10, 20, 35][random_int(0, 2)];
            $pending = $pu->deposits()->create([
                'gateway' => 'transactpay',
                'gateway_reference' => 'DEMO-'.strtoupper(bin2hex(random_bytes(4))),
                'amount_ngn' => $amt * self::RATE,
                'fee_ngn' => 0,
                'net_amount_ngn' => $amt * self::RATE,
                'rate_applied' => self::RATE,
                'amount_usd' => $amt,
                'method' => DepositMethod::BankTransfer,
                'status' => DepositStatus::Pending,
            ]);
            $this->backdate($pending, now()->subMinutes(random_int(2, 90)));
        }
    }

    private function makeOrder(WalletService $wallet, User $user, ServicePricing $priceRow, string $status): void
    {
        $cost = (float) $priceRow->cost;
        $userPrice = (float) $priceRow->user_price;
        $service = $priceRow->service;
        $country = $priceRow->country;

        $isPending = $status === OrderStatus::Pending->value;
        $isCompleted = $status === OrderStatus::Completed->value;
        $isRefundedByProvider = $status === OrderStatus::Refunded->value;
        $isFailed = in_array($status, [
            OrderStatus::Expired->value,
            OrderStatus::Cancelled->value,
            OrderStatus::Refunded->value,
        ], true);

        // Pending orders are "live" now; terminal ones are spread over 30 days.
        $createdAt = $isPending
            ? now()->subMinutes(random_int(1, 13))
            : now()->subDays(random_int(0, 29))->setTime(random_int(0, 23), random_int(0, 59));

        // Same profit rules OrderService records: completed/pending = spread;
        // provider-refunded = 0 (cost recovered); other failures = -cost (eaten).
        $profit = match (true) {
            $isRefundedByProvider => 0.0,
            $isFailed => round(-$cost, 4),
            default => round($userPrice - $cost, 4),
        };

        // Purchase debit (happens at buy time in production).
        $debit = $wallet->debit(
            $user,
            $userPrice,
            TransactionType::Purchase,
            "Number purchase: {$service->name} ({$country->name})",
        );

        $order = $user->orders()->create([
            'provider' => $service->provider,
            'provider_order_id' => 'DEMO-'.strtoupper(bin2hex(random_bytes(4))),
            'service_id' => $service->id,
            'country_id' => $country->id,
            'phone_number' => '+1'.random_int(2000000000, 9999999999),
            'cost' => $cost,
            'user_price' => $userPrice,
            'profit' => $profit,
            'status' => $status,
            'code' => $isCompleted ? (string) random_int(100000, 999999) : null,
            'expires_at' => $isPending
                ? now()->addMinutes(random_int(4, 15))
                : (clone $createdAt)->addMinutes(15),
            'refund_processed' => $isFailed,
            'provider_refunded' => $isRefundedByProvider,
            'provider_refund_amount' => $isRefundedByProvider ? $cost : null,
        ]);
        $this->backdate($order, $createdAt);

        $debit->reference()->associate($order)->save();

        // Failed/refunded → user refunded in full (net zero to them).
        if ($isFailed) {
            $wallet->refund($user, $userPrice, 'Auto-refund: no code received before expiry', $order);
        }
    }

    /** Set created_at/updated_at explicitly (bypasses fillable; not overridden since dirty). */
    private function backdate(Model $model, Carbon $when): void
    {
        $model->created_at = $when;
        $model->updated_at = $when;
        $model->save();
    }

    private function seedSettings(): void
    {
        Setting::set('site_name', 'DeraAuth');
        Setting::set('usd_ngn_rate', '1400');
        Setting::set('usd_ngn_buffer_percent', '2');
        Setting::set('default_markup_percentage', '25');
    }

    private function seedCatalog(): void
    {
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
