<?php

namespace App\Http\Controllers\Vendor;

use App\Enums\InventoryStatus;
use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Mail\ProductListedAdminMail;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceProduct;
use App\Support\AdminNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Vendor-side product + inventory management. EVERY query is scoped to the
 * signed-in vendor (MASTER §3): a vendor can never see or touch another
 * vendor's products, inventory, or orders. Credentials are written encrypted
 * (model casts) and never rendered back after creation.
 */
class ProductController extends Controller
{
    public function index(): View
    {
        return view('vendor.products.index', [
            'products' => $this->vendor()->products()->withCount('inventory')->latest()->paginate(15),
        ]);
    }

    public function create(): View
    {
        return view('vendor.products.create', [
            'categories' => MarketplaceCategory::active()->orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $vendor = $this->vendor();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'category_id' => ['required', 'exists:marketplace_categories,id'],
            'description' => ['required', 'string', 'max:4000'],
            'price_ngn' => ['required', 'numeric', 'min:1', 'max:100000000'],
            'preview_link' => ['nullable', 'url', 'max:2000', $this->safeUrlRule()],
            'terms' => ['nullable', 'string', 'max:2000'],
            'rights_attested' => ['accepted'],
        ]);

        $product = MarketplaceProduct::create([
            'vendor_id' => $vendor->id,
            'category_id' => $data['category_id'],
            'name' => $data['name'],
            'slug' => $this->uniqueSlug($data['name']),
            'description' => $data['description'],
            'price_ngn' => $data['price_ngn'],
            'preview_link' => $data['preview_link'] ?? null,
            'terms' => $data['terms'] ?? null,
            'status' => ProductStatus::Active,
        ]);

        // Nudge admins by email; the in-app bell picks it up regardless.
        AdminNotifier::mail(new ProductListedAdminMail($product));

        return redirect()->route('vendor.products.show', $product)
            ->with('status', 'Product created. Add accounts below to start selling.');
    }

    public function show(MarketplaceProduct $product): View
    {
        $this->authorizeProduct($product);

        return view('vendor.products.show', [
            'product' => $product->load('category'),
            'inventory' => $product->inventory()->latest()->paginate(20),
            'availableCount' => $product->availableCount(),
        ]);
    }

    public function update(Request $request, MarketplaceProduct $product): RedirectResponse
    {
        $this->authorizeProduct($product);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'price_ngn' => ['required', 'numeric', 'min:1', 'max:100000000'],
            'description' => ['required', 'string', 'max:4000'],
            'preview_link' => ['nullable', 'url', 'max:2000', $this->safeUrlRule()],
            'terms' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', 'in:active,paused,draft'],
        ]);

        $product->update([
            'name' => $data['name'],
            'price_ngn' => $data['price_ngn'],
            'description' => $data['description'],
            'preview_link' => $data['preview_link'] ?? null,
            'terms' => $data['terms'] ?? null,
            'status' => $data['status'],
        ]);

        return back()->with('status', 'Product updated.');
    }

    /**
     * Add one account (inventory record). The vendor must re-attest the right to
     * resell it; secrets are written to the encrypted columns.
     */
    public function storeInventory(Request $request, MarketplaceProduct $product): RedirectResponse
    {
        $this->authorizeProduct($product);

        $data = $request->validate([
            'username' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'max:255'],
            'account_link' => ['nullable', 'url', 'max:2000', $this->safeUrlRule()],
            'password' => ['nullable', 'string', 'max:1000'],
            'email_password' => ['nullable', 'string', 'max:1000'],
            'auth_key' => ['nullable', 'string', 'max:2000'],
            'rights_attested' => ['accepted'],
        ]);

        // Require at least one credential field so an empty account can't be listed.
        if (collect($data)->only(['username', 'email', 'account_link', 'password', 'email_password', 'auth_key'])
            ->filter(fn ($v) => filled($v))->isEmpty()) {
            return back()->with('error', 'Enter at least one credential field for the account.');
        }

        $product->inventory()->create([
            'status' => InventoryStatus::Available,
            'username' => $data['username'] ?? null,
            'email' => $data['email'] ?? null,
            'account_link' => $data['account_link'] ?? null,
            'password' => $data['password'] ?? null,
            'email_password' => $data['email_password'] ?? null,
            'auth_key' => $data['auth_key'] ?? null,
            'rights_attested' => true,
        ]);

        return back()->with('status', 'Account added to inventory.');
    }

    private function vendor(): \App\Models\Vendor
    {
        return Auth::user()->vendor;
    }

    /**
     * 404 (not 403) if the product isn't this vendor's, so a vendor can't even
     * confirm another vendor's product exists.
     */
    private function authorizeProduct(MarketplaceProduct $product): void
    {
        if ((int) $product->vendor_id !== (int) $this->vendor()->id) {
            throw new NotFoundHttpException;
        }
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'product';
        $slug = $base;
        $i = 2;

        while (MarketplaceProduct::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }

    /**
     * Reject unsafe URL schemes (javascript:, data:, etc.) on any link a vendor
     * supplies (MASTER §11). Returns a closure rule.
     */
    private function safeUrlRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }
            $scheme = strtolower((string) parse_url((string) $value, PHP_URL_SCHEME));
            if (! in_array($scheme, ['http', 'https'], true)) {
                $fail('Links must start with http:// or https://.');
            }
        };
    }
}
