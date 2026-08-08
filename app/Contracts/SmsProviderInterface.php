<?php

namespace App\Contracts;

use App\DataTransferObjects\OrderStatusResult;
use App\DataTransferObjects\PurchasedNumber;
use Illuminate\Support\Collection;

/**
 * Every SMS/number provider (SMSPool, Get A Text, and any future provider)
 * implements this and only this — app code never calls a provider directly.
 */
interface SmsProviderInterface
{
    /**
     * @return Collection<int, array{code: string, name: string}>
     */
    public function getServices(): Collection;

    /**
     * @return Collection<int, array{code: string, name: string}>
     */
    public function getCountries(): Collection;

    public function getPrice(string $countryCode, string $serviceCode): float;

    /**
     * @param  array<string, mixed>  $options  Provider-specific extras (e.g. area code, carrier lock).
     */
    public function purchaseNumber(string $countryCode, string $serviceCode, array $options = []): PurchasedNumber;

    public function checkStatus(string $providerOrderId): OrderStatusResult;

    public function cancelOrder(string $providerOrderId): bool;

    /**
     * Resend the SMS for an existing order. Returns false if the provider
     * has no such concept rather than throwing.
     */
    public function resend(string $providerOrderId): bool;

    /**
     * Our remaining balance at the provider — for admin monitoring, not the user wallet.
     */
    public function getBalance(): float;
}
