<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceProduct;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Admin-controlled marketplace categories (MASTER §5). Categories are the ONLY
 * taxonomy vendors may pick from; vendors can never create one. Admin can
 * create / edit / activate-deactivate / order them.
 */
class MarketplaceCategoryController extends Controller
{
    public function index(): View
    {
        return view('admin.marketplace.categories', [
            'categories' => MarketplaceCategory::orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        MarketplaceCategory::create([
            'name' => $data['name'],
            'slug' => $this->uniqueSlug($data['name']),
            'description' => $data['description'] ?? null,
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        AuditLog::record($request->user(), 'marketplace.category_created', $data['name']);

        return back()->with('status', "Category \"{$data['name']}\" created.");
    }

    public function update(Request $request, MarketplaceCategory $category): RedirectResponse
    {
        $data = $this->validated($request);

        $category->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => (bool) ($data['is_active'] ?? false),
        ]);

        AuditLog::record($request->user(), 'marketplace.category_updated', "#{$category->id} {$data['name']}");

        return back()->with('status', 'Category updated.');
    }

    public function destroy(Request $request, MarketplaceCategory $category): RedirectResponse
    {
        // Don't orphan products: block deletion while any product references this
        // category. The admin can deactivate it instead, or move the products.
        $productCount = MarketplaceProduct::where('category_id', $category->id)->count();
        if ($productCount > 0) {
            return back()->with('error', "\"{$category->name}\" still has {$productCount} product".($productCount === 1 ? '' : 's').". Move or remove them first, or just deactivate the category.");
        }

        $name = $category->name;
        $category->delete();

        AuditLog::record($request->user(), 'marketplace.category_deleted', "#{$category->id} {$name}");

        return back()->with('status', "Category \"{$name}\" deleted.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;
        $i = 2;

        while (MarketplaceCategory::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }
}
