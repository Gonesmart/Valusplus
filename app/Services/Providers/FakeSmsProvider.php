<?php

namespace App\Services\Providers;

use App\Contracts\SmsProviderInterface;
use App\DataTransferObjects\OrderStatusResult;
use App\DataTransferObjects\PurchasedNumber;
use App\Enums\OrderStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Deterministic in-memory fake used for local development/demo so the
 * storefront and order flow can be exercised end-to-end without ever
 * calling the real (live-key, no-sandbox) SMSPool/Get A Text APIs. Wired in
 * via config/providers.php when PROVIDERS_FAKE=true — see CLAUDE.md's
 * live-key guardrail. Never used in production.
 */
class FakeSmsProvider implements SmsProviderInterface
{
    private const ARRIVES_AFTER_SECONDS = 8;

    public function getServices(): Collection
    {
        return collect();
    }

    public function getCountries(): Collection
    {
        return collect();
    }

    public function getPrice(string $countryCode, string $serviceCode): float
    {
        return 0.0;
    }

    public function purchaseNumber(string $countryCode, string $serviceCode, array $options = []): PurchasedNumber
    {
        $orderId = 'fake_'.Str::random(12);

        Cache::put("fake-provider.{$orderId}", [
            'purchased_at' => now()->toIso8601String(),
        ], now()->addHour());

        return new PurchasedNumber(
            providerOrderId: $orderId,
            phoneNumber: $this->fakePhoneNumber($countryCode),
            cost: 0.0,
            expiresAt: now()->addMinutes(10),
        );
    }

    public function checkStatus(string $providerOrderId): OrderStatusResult
    {
        $state = Cache::get("fake-provider.{$providerOrderId}");

        if (! $state || ! Carbon::parse($state['purchased_at'])->addSeconds(self::ARRIVES_AFTER_SECONDS)->isPast()) {
            return new OrderStatusResult(status: OrderStatus::Pending);
        }

        if (! isset($state['code'])) {
            $state['code'] = (string) random_int(100000, 999999);
            Cache::put("fake-provider.{$providerOrderId}", $state, now()->addHour());
        }

        return new OrderStatusResult(
            status: OrderStatus::Completed,
            code: $state['code'],
            fullCode: "Your verification code is {$state['code']}. Don't share it with anyone.",
        );
    }

    public function cancelOrder(string $providerOrderId): bool
    {
        Cache::forget("fake-provider.{$providerOrderId}");

        return true;
    }

    public function resend(string $providerOrderId): bool
    {
        return true;
    }

    public function getBalance(): float
    {
        return 500.0;
    }

    private function fakePhoneNumber(string $countryCode): string
    {
        return match (strtoupper($countryCode)) {
            'US', '1' => '+1'.random_int(2000000000, 9999999999),
            'GB', '44' => '+44'.random_int(7000000000, 7999999999),
            'CA' => '+1'.random_int(2000000000, 9999999999),
            'NG', '234' => '+234'.random_int(7000000000, 9099999999),
            default => '+'.random_int(100000000000, 999999999999),
        };
    }
}
