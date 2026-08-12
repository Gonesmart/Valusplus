<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Mail\ProductApprovedMail;
use App\Mail\ProductRejectedMail;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceProduct;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Admin marketplace product oversight: the moderation queue (approve / reject
 * before a product goes live), plus edit and delete. A vendor's product is
 * created Pending and is never visible to customers until an admin approves it.
 */
class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('q', ''));

        $products = MarketplaceProduct::query()
            ->with(['vendor', 'category'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.marketplace.products.index', [
            'products' => $products,
            'status' => $status,
            'search' => $search,
            'pendingCount' => MarketplaceProduct::where('status', ProductStatus::Pending)->count(),
        ]);
    }

    public function edit(MarketplaceProduct $product): View
    {
        return view('admin.marketplace.products.edit', [
            'product' => $product->load(['vendor', 'category']),
            'categories' => MarketplaceCategory::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, MarketplaceProduct $product): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'category_id' => ['required', 'exists:marketplace_categories,id'],
            'description' => ['required', 'string', 'max:4000'],
            'price_ngn' => ['required', 'numeric', 'min:1', 'max:100000000'],
            'status' => ['required', 'string', 'in:draft,pending,active,paused,rejected'],
        ]);

        $product->update($data);

        return redirect()->route('admin.marketplace.products.index')
            ->with('status', 'Product updated.');
    }

    public function approve(MarketplaceProduct $product): RedirectResponse
    {
        $product->update([
            'status' => ProductStatus::Active,
            'rejection_reason' => null,
            'reviewed_at' => now(),
        ]);

        $this->notifyVendor($product, new ProductApprovedMail($product));

        return back()->with('status', "\"{$product->name}\" approved and is now live.");
    }

    public function reject(Request $request, MarketplaceProduct $product): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $product->update([
            'status' => ProductStatus::Rejected,
            'rejection_reason' => $data['reason'] ?? null,
            'reviewed_at' => now(),
        ]);

        $this->notifyVendor($product, new ProductRejectedMail($product, $data['reason'] ?? null));

        return back()->with('status', "\"{$product->name}\" rejected. The vendor has been notified.");
    }

    public function destroy(MarketplaceProduct $product): RedirectResponse
    {
        $name = $product->name;

        // Always clear unsold stock, it's safe to discard.
        $product->inventory()->where('status', \App\Enums\InventoryStatus::Available)->delete();

        // A product with past orders (or sold/held stock) can't be wiped: the
        // orders table references it and its buyers paid for those credentials.
        // Soft-delete it, that pulls it from the storefront and both product
        // lists while buyer purchase history keeps resolving it.
        if ($product->orders()->exists() || $product->inventory()->exists()) {
            $product->delete();

            return redirect()->route('admin.marketplace.products.index')
                ->with('status', "\"{$name}\" deleted.");
        }

        // Clean product (no orders, no sold stock): remove it for good.
        DB::transaction(function () use ($product) {
            $product->inventory()->delete();
            $product->forceDelete();
        });

        if ($product->image_path) {
            Storage::disk('public')->delete($product->image_path);
        }

        return redirect()->route('admin.marketplace.products.index')
            ->with('status', "\"{$name}\" deleted.");
    }

    private function notifyVendor(MarketplaceProduct $product, \Illuminate\Mail\Mailable $mailable): void
    {
        $email = $product->vendor?->user?->email;
        if (! $email) {
            return;
        }

        // After the response, so approve/reject returns instantly (SMTP is slow).
        dispatch(function () use ($email, $mailable) {
            try {
                Mail::to($email)->send($mailable);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Vendor product decision email failed', ['message' => $e->getMessage()]);
            }
        })->afterResponse();
    }
}
