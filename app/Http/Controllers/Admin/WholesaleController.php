<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceProduct;
use App\Models\Setting;
use App\Models\WholesaleCategory;
use App\Models\WholesaleProduct;
use App\Services\Wholesale\WholesaleManager;
use App\Support\WholesaleSupply;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Admin wholesale reselling: connect the wholesaler API, sync its catalogue into
 * staging, and DENY-BY-DEFAULT allowlist categories + import individual products
 * with our markup. Only imported products (owned by the reserved supply vendor)
 * are ever shown to customers; nothing imports automatically. This is the ONLY
 * place the real wholesaler name appears.
 */
class WholesaleController extends Controller
{
    private const PROVIDER = 'classytee';

    public function index(Request $request, WholesaleManager $manager): View
    {
        $categoryFilter = (string) $request->query('category', '');
        $search = trim((string) $request->query('q', ''));

        $products = WholesaleProduct::query()
            ->where('provider', self::PROVIDER)
            ->when($categoryFilter !== '', fn ($q) => $q->where('category_external_id', $categoryFilter))
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->with('product')
            ->orderByDesc('is_imported')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        $allowedIds = WholesaleCategory::where('provider', self::PROVIDER)->where('is_allowed', true)->pluck('external_id');

        return view('admin.wholesale.index', [
            'providerLabel' => $manager->label(self::PROVIDER),
            'apiKeyHint' => Setting::maskedSecret(self::PROVIDER.'_api_key'),
            'syncStatus' => json_decode((string) Setting::get('wholesale_sync_status', ''), true) ?: null,
            'categories' => WholesaleCategory::where('provider', self::PROVIDER)->orderBy('name')->get(),
            'allowedIds' => $allowedIds,
            'products' => $products,
            'categoryFilter' => $categoryFilter,
            'search' => $search,
            'marketplaceCategories' => MarketplaceCategory::orderBy('name')->get(),
            'defaultMarkup' => (float) Setting::get('default_markup_percentage', 20),
        ]);
    }

    /** Read-only upstream wallet balance check (never moves money). */
    public function balance(Request $request, WholesaleManager $manager): RedirectResponse
    {
        try {
            $balance = $manager->driver(self::PROVIDER)->getBalance();
        } catch (\Throwable $e) {
            return back()->with('error', 'Could not read the balance: '.$e->getMessage());
        }

        return back()->with('status', 'Supplier wallet balance: ₦'.number_format($balance, 2).'.');
    }

    public function saveKey(Request $request): RedirectResponse
    {
        $data = $request->validate(['api_key' => ['required', 'string', 'max:255']]);

        Setting::setSecret(self::PROVIDER.'_api_key', trim($data['api_key']));
        AuditLog::record($request->user(), 'wholesale.key_updated', self::PROVIDER);

        return back()->with('status', 'API key saved.');
    }

    public function sync(Request $request): RedirectResponse
    {
        Setting::set('wholesale_sync_status', json_encode([
            'provider' => self::PROVIDER,
            'state' => 'running',
            'message' => 'Sync started...',
            'at' => now()->toISOString(),
        ]));

        AuditLog::record($request->user(), 'wholesale.sync_started', self::PROVIDER);
        $this->spawnSync();

        return back()->with('status', 'Catalogue sync started. Categories and products appear here within a minute, refresh to see them.');
    }

    public function toggleCategory(Request $request, WholesaleCategory $category): RedirectResponse
    {
        $category->update(['is_allowed' => ! $category->is_allowed]);
        AuditLog::record($request->user(), 'wholesale.category_'.($category->is_allowed ? 'allowed' : 'blocked'), $category->name);

        return back()->with('status', "\"{$category->name}\" ".($category->is_allowed ? 'allowed' : 'blocked').'.');
    }

    /**
     * Import (or update) a staged product as a live marketplace product owned by
     * the supply vendor. Requires the category to be allowed and a rights
     * attestation, and the price must cover our cost.
     */
    public function import(Request $request, WholesaleProduct $product): RedirectResponse
    {
        $data = $request->validate([
            'category_id' => ['required', 'exists:marketplace_categories,id'],
            'price_ngn' => ['required', 'numeric', 'min:1', 'max:100000000'],
            'rights_attested' => ['accepted'],
        ]);

        if ($product->is_excluded) {
            return back()->with('error', 'This product is excluded. Un-exclude it first.');
        }

        $category = WholesaleCategory::where('provider', $product->provider)
            ->where('external_id', $product->category_external_id)
            ->first();

        if (! $category || ! $category->is_allowed) {
            return back()->with('error', 'Allow this product\'s category before importing it.');
        }

        if ((float) $data['price_ngn'] < (float) $product->cost_ngn) {
            return back()->with('error', 'Price is below our cost. Set a higher price.');
        }

        $live = $product->product_id ? MarketplaceProduct::withTrashed()->find($product->product_id) : null;

        $attributes = [
            'vendor_id' => WholesaleSupply::vendorId(),
            'category_id' => $data['category_id'],
            'name' => $product->name,
            'description' => $product->name,
            'price_ngn' => $data['price_ngn'],
            'cost_ngn' => $product->cost_ngn,
            // Give the product an image so it isn't blank: the supplier's
            // category icon (a real uploaded image always wins if set later).
            'external_image_url' => $category->icon_url,
            'source' => 'wholesale',
            'external_provider' => $product->provider,
            'external_id' => $product->external_id,
            'external_in_stock' => $product->in_stock,
            'external_stock_count' => $product->stock_count,
            'external_synced_at' => now(),
            'status' => ProductStatus::Active,
        ];

        if ($live) {
            $live->restore();
            $live->update($attributes);
        } else {
            $attributes['slug'] = $this->uniqueSlug($product->name);
            $live = MarketplaceProduct::create($attributes);
        }

        $product->update(['is_imported' => true, 'is_excluded' => false, 'product_id' => $live->id]);
        AuditLog::record($request->user(), 'wholesale.imported', "{$product->name} @ ₦{$data['price_ngn']}");

        return back()->with('status', "\"{$product->name}\" is live at ₦".number_format((float) $data['price_ngn'], 2).'.');
    }

    /** Exclude a product: block it from re-sync and pull it from the storefront. */
    public function exclude(Request $request, WholesaleProduct $product): RedirectResponse
    {
        if ($product->product_id) {
            MarketplaceProduct::where('id', $product->product_id)->update(['status' => ProductStatus::Paused]);
        }

        $product->update(['is_excluded' => true, 'is_imported' => false]);
        AuditLog::record($request->user(), 'wholesale.excluded', $product->name);

        return back()->with('status', "\"{$product->name}\" excluded and hidden from the store.");
    }

    public function unexclude(Request $request, WholesaleProduct $product): RedirectResponse
    {
        $product->update(['is_excluded' => false]);
        AuditLog::record($request->user(), 'wholesale.unexcluded', $product->name);

        return back()->with('status', "\"{$product->name}\" can be imported again.");
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'product';
        $slug = $base;
        $i = 2;

        while (MarketplaceProduct::withTrashed()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }

    private function spawnSync(): void
    {
        if (app()->runningUnitTests() || ! function_exists('exec')) {
            return;
        }

        $command = sprintf(
            '%s %s wholesale:sync %s --all >> %s 2>&1 &',
            escapeshellarg((string) config('catalog.php_cli_binary')),
            escapeshellarg(base_path('artisan')),
            escapeshellarg(self::PROVIDER),
            escapeshellarg(storage_path('logs/wholesale-sync.log')),
        );

        exec($command);
    }
}
