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
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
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
            'image_path' => $request->hasFile('image') ? $request->file('image')->store('products', 'public') : null,
            'preview_link' => $data['preview_link'] ?? null,
            'terms' => $data['terms'] ?? null,
            // Saved as a draft. The vendor adds account credentials next, then
            // submits it for admin review; only then does it enter the queue.
            'status' => ProductStatus::Draft,
        ]);

        return redirect()->route('vendor.products.show', $product)
            ->with('status', 'Product saved. Add at least one account below, then submit it for review.');
    }

    /**
     * Submit a draft (or previously rejected) product for admin review. Requires
     * at least one available account so the queue never holds empty listings.
     * Admins are alerted by email; the in-app bell picks it up regardless.
     */
    public function submit(MarketplaceProduct $product): RedirectResponse
    {
        $this->authorizeProduct($product);

        if (! in_array($product->status, [ProductStatus::Draft, ProductStatus::Rejected], true)) {
            return back()->with('error', 'This product has already been submitted.');
        }

        if ($product->availableCount() < 1) {
            return back()->with('error', 'Add at least one account before submitting for review.');
        }

        $product->update([
            'status' => ProductStatus::Pending,
            'rejection_reason' => null,
        ]);

        AdminNotifier::mail(new ProductListedAdminMail($product));

        return back()->with('status', 'Submitted for review. An admin will approve it shortly, then it goes live.');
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
            // Every product must carry an image. Only demand a new upload when the
            // product doesn't already have one, editing keeps the existing image.
            'image' => [Rule::requiredIf(! $product->image_path), 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'preview_link' => ['nullable', 'url', 'max:2000', $this->safeUrlRule()],
            'terms' => ['nullable', 'string', 'max:2000'],
            // Only meaningful for an already-approved product (toggle live/paused).
            'status' => ['nullable', 'in:active,paused'],
        ]);

        // A vendor can NEVER self-approve. An already-approved product (active or
        // paused) may toggle between those two; anything else keeps its current
        // status (a draft stays a draft; the vendor submits it explicitly).
        $approved = in_array($product->status, [ProductStatus::Active, ProductStatus::Paused], true);
        $newStatus = $approved
            ? (($data['status'] ?? 'active') === 'paused' ? ProductStatus::Paused : ProductStatus::Active)
            : $product->status;

        $update = [
            'name' => $data['name'],
            'price_ngn' => $data['price_ngn'],
            'description' => $data['description'],
            'preview_link' => $data['preview_link'] ?? null,
            'terms' => $data['terms'] ?? null,
            'status' => $newStatus,
        ];

        if ($request->hasFile('image')) {
            if ($product->image_path) {
                Storage::disk('public')->delete($product->image_path);
            }
            $update['image_path'] = $request->file('image')->store('products', 'public');
        }

        $product->update($update);

        return back()->with('status', $approved ? 'Product updated.' : 'Product updated and resubmitted for review.');
    }

    public function destroy(MarketplaceProduct $product): RedirectResponse
    {
        $this->authorizeProduct($product);

        $name = $product->name;
        $image = $product->image_path;

        // Always clear unsold stock, it's safe to discard.
        $product->inventory()->where('status', InventoryStatus::Available)->delete();

        // A product with past orders (or sold/held stock) can't be wiped from the
        // database: the orders table references it and its buyers paid for those
        // credentials. Soft-delete it, that removes it from the vendor's list and
        // the storefront while buyer purchase history keeps resolving it.
        if ($product->orders()->exists() || $product->inventory()->exists()) {
            $product->delete();

            return redirect()->route('vendor.products.index')->with('status', "\"{$name}\" deleted.");
        }

        // Clean product (no orders, no sold stock): remove it for good.
        $product->forceDelete();

        if ($image) {
            Storage::disk('public')->delete($image);
        }

        return redirect()->route('vendor.products.index')->with('status', "\"{$name}\" deleted.");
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

        // withTrashed: a soft-deleted product keeps its (unique) slug, so a new
        // product must not reuse it or the DB unique index would reject the insert.
        while (MarketplaceProduct::withTrashed()->where('slug', $slug)->exists()) {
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
