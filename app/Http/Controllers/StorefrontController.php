<?php

namespace App\Http\Controllers;

use App\Exceptions\InsufficientBalanceException;
use App\Exceptions\NoProviderAvailableException;
use App\Models\CanonicalService;
use App\Models\Country;
use App\Services\CanonicalCatalog;
use App\Services\OrderService;
use App\Services\PricingCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Throwable;

/**
 * The unified storefront: one catalogue where a customer picks a country and a
 * service and sees a single price, no "servers", no provider names. The server
 * resolves the cheapest active provider offer at buy time (protect-margin:
 * the price shown is markup on the cheapest cost), then delegates the actual
 * purchase to the existing OrderService.
 *
 * Increment 2 fulfils from that single cheapest provider only (no fallback
 * waterfall yet). Nothing here ever exposes a raw provider name to the
 * customer, in the list, the price, or an error message.
 */
class StorefrontController extends Controller
{
    public function __construct(
        private readonly CanonicalCatalog $catalog,
        private readonly PricingCalculator $pricing,
        private readonly OrderService $orders,
    ) {}

    public function index(Request $request): View
    {
        $countries = $this->countryOptions();

        // Default to the first country if the requested one isn't a real,
        // active option (or none was given).
        $selectedIso = (string) $request->query('country', '');
        if (! $countries->firstWhere('iso', $selectedIso)) {
            $selectedIso = (string) ($countries->first()['iso'] ?? '');
        }

        $search = $request->query('q');

        $items = $selectedIso === ''
            ? collect()
            : $this->catalog->availableForCountry($selectedIso, $search)->map(fn (array $row) => [
                'canonical_service_id' => $row['canonical']->id,
                'name' => $row['canonical']->name,
                'price_ngn' => $this->pricing->convertUsdToNgn($row['offer']->userPrice),
            ]);

        return view('storefront.index', [
            'countries' => $countries,
            'selectedIso' => $selectedIso,
            'search' => $search,
            'items' => $items,
            // The live "Recent SMS Orders" panel (polls dashboard.recent-orders).
            'recentOrders' => $request->user()->orders()->with(['service', 'country'])->latest()->limit(6)->get(),
        ]);
    }

    public function buy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'canonical_service_id' => ['required', 'integer', 'exists:canonical_services,id'],
            'country' => ['required', 'string', 'max:8'],
        ]);

        $canonical = CanonicalService::findOrFail($validated['canonical_service_id']);

        // The provider is chosen SERVER-SIDE at buy time (never a client-supplied
        // id): purchaseCheapest re-reads the live catalogue and waterfalls
        // cheapest-first through every provider still within the margin,
        // refunding itself if they all fail.
        try {
            $order = $this->orders->purchaseCheapest($request->user(), $canonical, $validated['country']);
        } catch (InsufficientBalanceException) {
            return back()->with('error', 'Insufficient wallet balance, please fund your wallet first.');
        } catch (NoProviderAvailableException) {
            return back()->with('error', 'This service is temporarily unavailable for the selected country. If your wallet was charged, it has already been refunded automatically. Please try another.');
        } catch (Throwable $e) {
            // The raw provider message (which names the real supplier) is only
            // logged. The customer sees a generic, non-revealing message.
            report($e);

            return back()->with('error', 'This number is temporarily unavailable. If your wallet was charged, it has already been refunded automatically. Please try again.');
        }

        return redirect()->route('orders.show', $order);
    }

    /**
     * Active countries deduped by ISO code (the catalogue has one country row
     * per provider, so the same ISO appears several times). One entry per ISO,
     * name taken from any provider's row, alphabetical.
     *
     * @return Collection<int, array{iso: string, name: string}>
     */
    private function countryOptions(): Collection
    {
        return Country::query()
            ->where('is_active', true)
            ->whereNotNull('iso_code')
            ->orderBy('name')
            ->get()
            ->groupBy(fn (Country $c) => strtoupper($c->iso_code))
            ->map(fn (Collection $group) => [
                'iso' => strtoupper($group->first()->iso_code),
                'name' => $group->first()->name,
            ])
            ->sortBy('name')
            ->values();
    }
}
