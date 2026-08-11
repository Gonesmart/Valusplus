<?php

namespace App\Http\Controllers\Admin;

use App\Enums\InventoryStatus;
use App\Enums\ProductStatus;
use App\Enums\VendorStatus;
use App\Enums\VendorTier;
use App\Http\Controllers\Controller;
use App\Models\Vendor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Admin management of vendor (seller) accounts: edit display name / status /
 * tier, or delete the vendor account (revokes seller access and removes their
 * still-listed products). Deleting the Vendor does NOT delete the underlying
 * user login, only their seller role.
 */
class VendorController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $vendors = Vendor::query()
            ->with('user')
            ->withCount('products')
            ->when($search !== '', fn ($q) => $q->where('display_name', 'like', "%{$search}%")
                ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$search}%")))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.vendors.index', ['vendors' => $vendors, 'search' => $search]);
    }

    public function edit(Vendor $vendor): View
    {
        return view('admin.vendors.edit', [
            'vendor' => $vendor->load('user')->loadCount('products'),
            'statuses' => VendorStatus::cases(),
            'tiers' => VendorTier::cases(),
        ]);
    }

    public function update(Request $request, Vendor $vendor): RedirectResponse
    {
        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:120'],
            'status' => ['required', Rule::enum(VendorStatus::class)],
            'tier' => ['required', Rule::enum(VendorTier::class)],
        ]);

        $vendor->update($data);

        return redirect()->route('admin.vendors.index')->with('status', 'Vendor updated.');
    }

    public function destroy(Vendor $vendor): RedirectResponse
    {
        $name = $vendor->display_name;

        DB::transaction(function () use ($vendor) {
            // Remove still-listed products + their unsold stock. Sold inventory
            // stays (tied to completed orders); orders themselves are untouched.
            foreach ($vendor->products()->whereIn('status', [
                ProductStatus::Draft, ProductStatus::Pending, ProductStatus::Active,
                ProductStatus::Paused, ProductStatus::Rejected,
            ])->get() as $product) {
                $product->inventory()->where('status', InventoryStatus::Available)->delete();
                // Keep products that still have sold inventory for order history;
                // otherwise delete outright.
                if ($product->inventory()->exists()) {
                    $product->update(['status' => ProductStatus::Paused]);
                } else {
                    $product->delete();
                }
            }

            $vendor->delete();
        });

        return redirect()->route('admin.vendors.index')
            ->with('status', "Vendor \"{$name}\" removed. Their login remains as a normal user.");
    }
}
