<?php

namespace App\Http\Controllers\Marketplace;

use App\Enums\InventoryStatus;
use App\Http\Controllers\Controller;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceProduct;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Public-facing marketplace storefront. Shows only Active products that have at
 * least one available account. CREDENTIALS ARE NEVER LOADED OR RENDERED HERE
 * (MASTER §9): the product page shows the description, price, vendor name and an
 * optional preview link only. Gated by the marketplace feature flag.
 */
class StorefrontController extends Controller
{
    public function index(Request $request): View
    {
        $this->assertEnabled();

        $category = (string) $request->input('category', '');
        $search = trim((string) $request->input('search', ''));

        $products = MarketplaceProduct::query()
            ->active()
            // In stock = a manual product with an available account, OR a
            // wholesale product the upstream reports in stock.
            ->where(function ($q) {
                $q->whereHas('inventory', fn ($i) => $i->where('status', InventoryStatus::Available))
                    ->orWhere(fn ($w) => $w->where('source', 'wholesale')->where('external_in_stock', true));
            })
            ->with(['vendor', 'category'])
            ->withCount(['inventory as available_count' => fn ($q) => $q->where('status', InventoryStatus::Available)])
            ->when($category !== '', fn ($q) => $q->whereHas('category', fn ($c) => $c->where('slug', $category)))
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->latest()
            ->paginate(18)
            ->withQueryString();

        return view('marketplace.storefront', [
            'products' => $products,
            'categories' => MarketplaceCategory::active()->orderBy('sort_order')->orderBy('name')->get(),
            'category' => $category,
            'search' => $search,
        ]);
    }

    public function show(MarketplaceProduct $product): View
    {
        $this->assertEnabled();

        // Only a live, in-stock product is viewable to a buyer.
        if ($product->status->value !== 'active') {
            throw new NotFoundHttpException;
        }

        $product->load(['vendor', 'category']);

        return view('marketplace.product', [
            'product' => $product,
            // Wholesale products report upstream stock; manual ones count rows.
            'availableCount' => $product->stockCount(),
        ]);
    }

    private function assertEnabled(): void
    {
        if (! config('marketplace.feature_enabled')) {
            throw new NotFoundHttpException;
        }
    }
}
