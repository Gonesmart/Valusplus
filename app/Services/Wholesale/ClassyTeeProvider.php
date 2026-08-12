<?php

namespace App\Services\Wholesale;

use App\Contracts\WholesaleProvider;
use App\DataTransferObjects\WholesalePurchase;
use App\Exceptions\WholesaleException;
use App\Models\Setting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * ClassyTee wholesaler adapter (https://classyteelogs.com.ng/api/v1). Bearer
 * API key; prices are NGN; POST /purchase returns credentials immediately, and
 * GET /order re-fetches them. The key resolves from admin Settings first
 * (encrypted `classytee_api_key`), then the config/.env fallback, never the
 * browser.
 */
class ClassyTeeProvider implements WholesaleProvider
{
    public function __construct(private readonly array $config = []) {}

    public function getBalance(): float
    {
        $data = $this->get('balance')['data'] ?? [];

        return (float) ($data['balance'] ?? 0);
    }

    public function getCategories(): Collection
    {
        return collect($this->get('categories')['data'] ?? [])->map(fn (array $c) => [
            'external_id' => (string) ($c['category_id'] ?? ''),
            'name' => (string) ($c['category_name'] ?? 'Category'),
            'slug' => isset($c['slug']) ? (string) $c['slug'] : null,
            'icon_url' => isset($c['category_icon']) ? (string) $c['category_icon'] : null,
            'description' => isset($c['description']) ? (string) $c['description'] : null,
        ])->filter(fn ($c) => $c['external_id'] !== '')->values();
    }

    public function getProducts(?string $categoryExternalId = null): Collection
    {
        $query = $categoryExternalId !== null ? ['category_id' => $categoryExternalId] : [];

        return collect($this->get('products', $query)['products'] ?? [])->map(fn (array $p) => [
            'external_id' => (string) ($p['product_id'] ?? ''),
            'category_external_id' => $categoryExternalId,
            'name' => (string) ($p['name'] ?? 'Product'),
            'cost_ngn' => (float) ($p['price'] ?? 0),
            'stock_count' => (int) ($p['stock_count'] ?? 0),
            'in_stock' => (bool) ($p['in_stock'] ?? false),
            'min_order' => (int) ($p['min_order'] ?? 1),
            'max_order' => isset($p['max_order']) ? (int) $p['max_order'] : null,
        ])->filter(fn ($p) => $p['external_id'] !== '')->values();
    }

    public function purchase(string $externalId, int $quantity = 1): WholesalePurchase
    {
        try {
            $response = $this->client()->post($this->url('purchase'), [
                'product_id' => $externalId,
                'quantity' => max(1, $quantity),
            ]);
        } catch (Throwable $e) {
            // A network failure mid-purchase: the supplier may have charged us,
            // so this is UNCERTAIN, the caller refunds the buyer and flags it.
            throw WholesaleException::uncertain('Could not confirm the purchase with the supplier. '.$e->getMessage());
        }

        $body = $response->json() ?? [];

        if (! $response->successful() || ($body['status'] ?? null) !== 'success') {
            $message = (string) ($body['message'] ?? 'Purchase was declined by the supplier.');
            throw new WholesaleException($message, outOfStock: $this->looksOutOfStock($message));
        }

        $credentials = collect($body['delivered_items'] ?? [])
            ->map(fn ($item) => (string) ($item['credentials'] ?? ''))
            ->filter(fn ($c) => $c !== '')
            ->values()
            ->all();

        if ($credentials === []) {
            throw new WholesaleException('The supplier confirmed the order but delivered no credentials.');
        }

        $orderId = (string) ($body['order_details']['order_id'] ?? '');

        return new WholesalePurchase($orderId, $credentials, $body);
    }

    public function getOrder(string $externalOrderId): ?array
    {
        try {
            $body = $this->get('order', ['order_id' => $externalOrderId]);
        } catch (WholesaleException) {
            return null;
        }

        return ($body['status'] ?? null) === 'success' ? ($body['order_data'] ?? null) : null;
    }

    /** GET a v1 endpoint and decode JSON, or throw a WholesaleException. */
    private function get(string $path, array $query = []): array
    {
        try {
            $response = $this->client()->get($this->url($path), $query);
        } catch (Throwable $e) {
            throw new WholesaleException('Could not reach the supplier. '.$e->getMessage());
        }

        if ($response->status() === 401 || $response->status() === 403) {
            throw new WholesaleException('The supplier rejected the API key.');
        }

        $body = $response->json();

        if (! is_array($body)) {
            throw new WholesaleException('The supplier returned an unexpected response.');
        }

        return $body;
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl('')
            ->timeout(30)
            ->acceptJson()
            ->withToken($this->apiKey());
    }

    private function url(string $path): string
    {
        return rtrim((string) ($this->config['base_url'] ?? config('wholesale.classytee.base_url')), '/').'/'.$path;
    }

    private function apiKey(): string
    {
        $fromSetting = Setting::getSecret('classytee_api_key');

        return $fromSetting !== null && $fromSetting !== ''
            ? $fromSetting
            : (string) ($this->config['api_key'] ?? config('wholesale.classytee.api_key', ''));
    }

    private function looksOutOfStock(string $message): bool
    {
        return str_contains(mb_strtolower($message), 'stock') || str_contains(mb_strtolower($message), 'sold out');
    }
}
