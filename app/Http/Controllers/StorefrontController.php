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
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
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

    /** Storefront cards per page; the list paginates and the search box narrows. */
    private const PER_PAGE = 60;

    public function index(Request $request): View
    {
        $countries = $this->countryOptions();

        // A "buy this" intent carried from a public pricing card through signup
        // (RegisteredUserController / AuthenticatedSessionController stash it).
        // Consume it ONCE, only when the user hasn't picked a country/search of
        // their own, so the first storefront load pre-selects what they chose.
        $intent = null;
        if (session()->has('buy_intent') && ! $request->hasAny(['country', 'q'])) {
            $intent = session()->pull('buy_intent');
        }

        // Default to the first country if the requested one isn't a real,
        // active option (or none was given).
        $selectedCountry = (string) $request->query('country', $intent['country'] ?? '');
        if (! $countries->contains($selectedCountry)) {
            $selectedCountry = (string) ($countries->first() ?? '');
        }

        $search = $request->query('q', $intent['service'] ?? null);

        $all = $selectedCountry === ''
            ? collect()
            : $this->catalog->availableForCountry($selectedCountry, $search);

        // Paginate the matched catalogue so a customer can browse every service
        // page by page (not just a capped slice). Only the current page's rows
        // are price-converted. Country + search are carried on the page links.
        $total = $all->count();
        $page = Paginator::resolveCurrentPage();
        $pageRows = $all->forPage($page, self::PER_PAGE)->map(fn (array $row) => [
            'canonical_service_id' => $row['canonical']->id,
            'name' => $row['canonical']->name,
            'price_ngn' => $this->pricing->convertUsdToNgn($row['offer']->userPrice),
        ])->values();

        $items = new LengthAwarePaginator($pageRows, $total, self::PER_PAGE, $page, [
            'path' => Paginator::resolveCurrentPath(),
            'query' => $request->query(),
        ]);

        return view('storefront.index', [
            'countries' => $countries,
            'selectedCountry' => $selectedCountry,
            'search' => $search,
            'items' => $items,
            'total' => $total,
            // The live "Recent SMS Orders" panel (polls dashboard.recent-orders).
            'recentOrders' => $request->user()->orders()->with(['service', 'country'])->latest()->limit(6)->get(),
            // Admin-managed promo banner (null when the admin has it toggled off).
            'advert' => \App\Support\Advert::enabled() ? \App\Support\Advert::data() : null,
        ]);
    }

    public function buy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'canonical_service_id' => ['required', 'integer', 'exists:canonical_services,id'],
            'country' => ['required', 'string', 'max:100'],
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
     * Distinct active country NAMES (the catalogue has one country row per
     * provider, all sharing the same name, so the same name appears several
     * times). Purely-numeric names are smspool artefacts for unnamed countries
     * and are excluded. Alphabetical, deduped case-insensitively.
     *
     * @return Collection<int, string>
     */
    private function countryOptions(): Collection
    {
        return Country::query()
            ->where('is_active', true)
            ->whereNotNull('name')
            ->where('name', '!=', '')
            ->orderBy('name')
            ->pluck('name')
            ->reject(fn (string $name) => is_numeric(trim($name)))
            // Fold provider naming variants (US/USA/United States, UK/GB/United
            // Kingdom) into a single option so the same country never splits.
            ->map(fn (string $name) => \App\Support\CountryNormalizer::canonical($name))
            ->unique(fn (string $name) => mb_strtolower(trim($name)))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }
}
