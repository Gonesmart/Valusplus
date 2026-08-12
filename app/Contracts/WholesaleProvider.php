<?php

namespace App\Contracts;

use App\DataTransferObjects\WholesalePurchase;
use Illuminate\Support\Collection;

/**
 * An upstream account wholesaler we resell from. Every provider implements this
 * one interface; adding a wholesaler is one class + one config entry. All calls
 * are server-side (keys never reach the browser) and prices are NGN.
 */
interface WholesaleProvider
{
    /** Our wallet balance at the wholesaler (NGN), for admin monitoring. */
    public function getBalance(): float;

    /**
     * All active categories.
     *
     * @return Collection<int, array{external_id: string, name: string, slug: ?string, icon_url: ?string, description: ?string}>
     */
    public function getCategories(): Collection;

    /**
     * Products, optionally filtered by a category external id.
     *
     * @return Collection<int, array{external_id: string, category_external_id: ?string, name: string, cost_ngn: float, stock_count: int, in_stock: bool, min_order: int, max_order: ?int}>
     */
    public function getProducts(?string $categoryExternalId = null): Collection;

    /**
     * Buy a product. Debits our upstream wallet and returns the credentials
     * immediately. Throws App\Exceptions\WholesaleException on failure (out of
     * stock, insufficient upstream balance, bad response).
     */
    public function purchase(string $externalId, int $quantity = 1): WholesalePurchase;

    /**
     * Re-fetch a past order's credentials (recovery after a lost response).
     * Returns null when the order can't be found.
     *
     * @return array<string, mixed>|null
     */
    public function getOrder(string $externalOrderId): ?array;
}
