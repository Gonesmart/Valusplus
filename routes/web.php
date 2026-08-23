<?php

use App\Http\Controllers\AnnouncementDismissalController;
use App\Http\Controllers\CryptoDepositController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepositController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\ManualDepositController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\StorefrontController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\WalletController;
use App\Http\Controllers\Webhooks\NowPaymentsWebhookController;
use App\Http\Controllers\Webhooks\ProviderWebhookController;
use App\Http\Controllers\Webhooks\TransactPayWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $countries = \App\Support\PublicCatalog::countryNames();

    return view('welcome', [
        // Powers the homepage's live pricing widget (country picker -> feed).
        'countries' => $countries,
        'defaultCountry' => (string) ($countries->first(fn ($c) => in_array(mb_strtolower($c), ['united states', 'usa', 'us'], true)) ?? $countries->first() ?? ''),
    ]);
});

// Public info pages (header/footer marketing layout). Static content, so a
// plain Route::view is enough, no controller needed.
// Conversion landing page (done-for-you reseller website offer). Standalone,
// no nav, WhatsApp CTA. Copy/link are in the view.
Route::view('/reseller', 'reseller')->name('reseller');
// Paid-advertising destination. A concise, neutral introduction to the
// platform whose only job is: ad -> here -> Create Your Account. Deliberately
// light on product detail; the full homepage lives at '/'.
Route::get('/get-started', function () {
    $countries = \App\Support\PublicCatalog::countryNames();

    return view('get-started', [
        'countries' => $countries,
        'defaultCountry' => (string) ($countries->first(fn ($c) => in_array(mb_strtolower($c), ['united states', 'usa', 'us'], true)) ?? $countries->first() ?? ''),
    ]);
})->name('get-started');
// Public pricing: a standalone page plus a JSON feed. Unauthenticated, reuses
// the storefront's price conversion, never exposes a provider name (country +
// service + Naira only). Powers the homepage and landing-page pricing widgets.
Route::get('/pricing', [\App\Http\Controllers\PricingController::class, 'index'])->name('pricing');
Route::get('/pricing/feed', [\App\Http\Controllers\PricingController::class, 'feed'])->name('pricing.feed');
Route::view('/faq', 'legal.faq')->name('faq');
Route::view('/terms', 'legal.terms')->name('terms');
Route::view('/anti-fraud-policy', 'legal.anti-fraud')->name('policy');
// Funnel copies of the legal pages: same content, minimal funnel chrome so an
// ad visitor never lands on the full homepage from the footer.
Route::view('/get-started/terms', 'legal.terms', ['funnel' => true])->name('get-started.terms');
Route::view('/get-started/anti-fraud-policy', 'legal.anti-fraud', ['funnel' => true])->name('get-started.policy');
Route::view('/contact', 'legal.contact')->name('contact');
Route::post('/newsletter', [\App\Http\Controllers\NewsletterController::class, 'store'])->name('newsletter.subscribe');

// Server-to-server payment webhook, no auth, no CSRF (see bootstrap/app.php).
// Authenticity is enforced by re-verifying every event against TransactPay.
Route::post('/webhooks/transactpay', TransactPayWebhookController::class)->name('webhooks.transactpay');

// NOWPayments IPN. Same trust model as the provider webhooks: the signature
// is verified, then the payment is re-verified server-side
// (DepositService::creditCrypto -> getPaymentStatus) before any wallet is
// credited. The payload's own status/amount are never trusted.
Route::post('/webhooks/nowpayments', NowPaymentsWebhookController::class)->name('webhooks.nowpayments');

// Provider status webhooks, same trust model: logged + re-verified server-side
// (OrderService::checkOrderStatus) before any order/money state changes.
Route::post('/webhooks/smspool', [ProviderWebhookController::class, 'smspool'])->name('webhooks.smspool');
Route::post('/webhooks/getatext', [ProviderWebhookController::class, 'getatext'])->name('webhooks.getatext');
Route::post('/webhooks/daisy', [ProviderWebhookController::class, 'daisy'])->name('webhooks.daisy');

// eSIM provider webhooks (eSIM Access / eSIM Go). Same trust model: logged +
// re-verified server-side (EsimOrderService::checkOrderStatus) before any
// order/profile/money state changes.
Route::post('/webhooks/esim-access', [\App\Http\Controllers\Webhooks\EsimWebhookController::class, 'esimaccess'])->name('webhooks.esim-access');
Route::post('/webhooks/esim-go', [\App\Http\Controllers\Webhooks\EsimWebhookController::class, 'esimgo'])->name('webhooks.esim-go');

Route::middleware(['auth'])->group(function () {
    // Change own password, available to both customers and admins.
    Route::get('/account/password', [\App\Http\Controllers\Settings\PasswordController::class, 'edit'])->name('account.password.edit');
    Route::put('/account/password', [\App\Http\Controllers\Settings\PasswordController::class, 'update'])->name('account.password.update');
    // Account deletion is request-and-approve: the customer requests, an admin
    // approves and deletes. The customer can cancel their own pending request.
    Route::post('/account/deletion-request', [\App\Http\Controllers\Settings\AccountController::class, 'requestDeletion'])->name('account.deletion.request');
    Route::delete('/account/deletion-request', [\App\Http\Controllers\Settings\AccountController::class, 'cancelDeletion'])->name('account.deletion.cancel');

    // Clear the notification badge ("mark all as read").
    Route::post('/account/notifications/read', [\App\Http\Controllers\Settings\NotificationController::class, 'markRead'])->name('account.notifications.read');

    // Self-serve SMS API keys (reseller/developer access).
    Route::get('/account/api-keys', [\App\Http\Controllers\Settings\ApiKeyController::class, 'index'])->name('account.api-keys.index');
    Route::post('/account/api-keys', [\App\Http\Controllers\Settings\ApiKeyController::class, 'store'])->name('account.api-keys.store');
    Route::delete('/account/api-keys/{apiKey}', [\App\Http\Controllers\Settings\ApiKeyController::class, 'destroy'])->name('account.api-keys.destroy');

    // Marketplace: any authenticated user can apply to become a vendor. Gated
    // by the feature flag in the controller; applications are manually approved.
    Route::get('/vendor/apply', [\App\Http\Controllers\Marketplace\VendorApplicationController::class, 'create'])->name('vendor.apply');
    Route::post('/vendor/apply', [\App\Http\Controllers\Marketplace\VendorApplicationController::class, 'store'])->name('vendor.apply.store');

    // Marketplace storefront + buyer orders. Gated by the feature flag in the
    // controllers. Credentials are only ever revealed to the purchaser of a
    // completed order on the purchase page.
    Route::get('/marketplace', [\App\Http\Controllers\Marketplace\StorefrontController::class, 'index'])->name('marketplace.index');
    Route::get('/marketplace/product/{product}', [\App\Http\Controllers\Marketplace\StorefrontController::class, 'show'])->name('marketplace.show');
    Route::post('/marketplace/product/{product}/buy', [\App\Http\Controllers\Marketplace\OrderController::class, 'buy'])->name('marketplace.buy');
    Route::get('/marketplace/purchases', [\App\Http\Controllers\Marketplace\OrderController::class, 'index'])->name('marketplace.purchases.index');
    Route::get('/marketplace/purchases/{order}', [\App\Http\Controllers\Marketplace\OrderController::class, 'show'])->name('marketplace.purchases.show');
    // Buyer opens a dispute against their own order within the protection window.
    Route::post('/marketplace/purchases/{order}/dispute', [\App\Http\Controllers\Marketplace\DisputeController::class, 'store'])->name('marketplace.purchases.dispute');

    // The unified storefront IS the dashboard: one catalogue, pick country +
    // service, one price, cheapest in-stock provider resolved server-side at
    // buy time (Increments 2-4 retired the old per-provider "server" tabs).
    Route::get('/dashboard', [StorefrontController::class, 'index'])->name('dashboard');
    Route::post('/buy', [StorefrontController::class, 'buy'])->name('storefront.buy');
    // Live "Recent SMS Orders" panel polling (unchanged).
    Route::get('/dashboard/recent-orders', [DashboardController::class, 'recentOrders'])->name('dashboard.recent-orders');

    Route::post('/orders', [OrderController::class, 'store'])->name('orders.store');
    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::get('/orders/{order}/status', [OrderController::class, 'status'])->name('orders.status');
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');

    Route::post('/favorites/toggle', [FavoriteController::class, 'toggle'])->name('favorites.toggle');

    // eSIM storefront + orders. Gated by config('esim.feature_enabled'); every
    // route 404s while the module is off. Plans are the unified aggregator, one
    // catalogue, providers masked (EsimProvider), same as the SMS storefront.
    Route::get('/esims', [\App\Http\Controllers\EsimStorefrontController::class, 'index'])->name('esim.index');
    Route::get('/esims/plan/{plan}', [\App\Http\Controllers\EsimStorefrontController::class, 'show'])->name('esim.show');
    Route::post('/esims/plan/{plan}/buy', [\App\Http\Controllers\EsimOrderController::class, 'buy'])->name('esim.buy');
    Route::get('/my-esims', [\App\Http\Controllers\EsimOrderController::class, 'index'])->name('esim.orders.index');
    Route::get('/my-esims/{order}', [\App\Http\Controllers\EsimOrderController::class, 'show'])->name('esim.orders.show');
    Route::get('/my-esims/{order}/status', [\App\Http\Controllers\EsimOrderController::class, 'status'])->name('esim.orders.status');
    Route::post('/my-esims/{order}/topup/{plan}', [\App\Http\Controllers\EsimOrderController::class, 'topup'])->name('esim.orders.topup');
    Route::post('/my-esims/{order}/cancel', [\App\Http\Controllers\EsimOrderController::class, 'cancel'])->name('esim.orders.cancel');

    Route::post('/announcement/dismiss', [AnnouncementDismissalController::class, 'store'])->name('announcement.dismiss');

    Route::get('/deposits', [DepositController::class, 'index'])->name('deposits.index');
    Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions.index');
    Route::get('/services', [ServiceController::class, 'index'])->name('services.index');

    Route::get('/wallet', [WalletController::class, 'index'])->name('wallet.index');
    Route::post('/wallet/deposit', [WalletController::class, 'deposit'])->name('wallet.deposit');
    Route::get('/wallet/transfer/{deposit}', [WalletController::class, 'transfer'])->name('wallet.transfer');
    Route::get('/wallet/transfer/{deposit}/status', [WalletController::class, 'transferStatus'])->name('wallet.transfer.status');
    Route::get('/wallet/callback', [WalletController::class, 'callback'])->name('wallet.callback');

    // Manual bank transfer: show the admin-set account, take a receipt upload,
    // then hand off to support. Entry points (amount form + create) are gated
    // by the manual_deposit_enabled Setting; show/upload/receipt-view stay
    // ungated so an in-flight deposit still completes if the toggle is flipped
    // off, and so an admin can always stream a receipt.
    Route::middleware('manual-deposits-enabled')->group(function () {
        Route::get('/wallet/manual', [ManualDepositController::class, 'create'])->name('wallet.manual.create');
        Route::post('/wallet/manual', [ManualDepositController::class, 'store'])->name('wallet.manual.store');
    });
    Route::get('/wallet/manual/{deposit}', [ManualDepositController::class, 'show'])->name('wallet.manual.show');
    Route::post('/wallet/manual/{deposit}/receipt', [ManualDepositController::class, 'uploadReceipt'])->name('wallet.manual.receipt.upload');
    Route::get('/wallet/manual/{deposit}/receipt/view', [ManualDepositController::class, 'receipt'])->name('wallet.manual.receipt');

    // "Pay with crypto", never the gateway name to the customer. Gated by
    // EnsureCryptoDepositsAreEnabled (config('services.nowpayments.
    // crypto_deposits_enabled')) so it can be switched off per environment.
    Route::middleware('crypto-deposits-enabled')->prefix('wallet/crypto')->name('wallet.crypto.')->group(function () {
        Route::get('/', [CryptoDepositController::class, 'pickCoin'])->name('coin');
        Route::post('/', [CryptoDepositController::class, 'selectCoin'])->name('coin.select');
        Route::get('/{currency}/amount', [CryptoDepositController::class, 'amount'])->name('amount');
        Route::post('/{currency}/amount', [CryptoDepositController::class, 'storeAmount'])->name('amount.store');
        Route::get('/{deposit}/pay', [CryptoDepositController::class, 'pay'])->name('pay');
    });
});

// Vendor dashboard, gated to approved active vendors (and the marketplace
// feature flag) by the `vendor` middleware. Everything here is scoped to the
// signed-in vendor's own data.
Route::middleware(['auth', 'vendor'])->prefix('vendor')->name('vendor.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Vendor\DashboardController::class, 'index'])->name('dashboard');

    Route::get('/products', [\App\Http\Controllers\Vendor\ProductController::class, 'index'])->name('products.index');
    Route::get('/products/create', [\App\Http\Controllers\Vendor\ProductController::class, 'create'])->name('products.create');
    Route::post('/products', [\App\Http\Controllers\Vendor\ProductController::class, 'store'])->name('products.store');
    Route::get('/products/{product}', [\App\Http\Controllers\Vendor\ProductController::class, 'show'])->name('products.show');
    Route::put('/products/{product}', [\App\Http\Controllers\Vendor\ProductController::class, 'update'])->name('products.update');
    Route::delete('/products/{product}', [\App\Http\Controllers\Vendor\ProductController::class, 'destroy'])->name('products.destroy');
    Route::post('/products/{product}/submit', [\App\Http\Controllers\Vendor\ProductController::class, 'submit'])->name('products.submit');
    Route::post('/products/{product}/inventory', [\App\Http\Controllers\Vendor\ProductController::class, 'storeInventory'])->name('products.inventory.store');

    Route::get('/sales', [\App\Http\Controllers\Vendor\SalesController::class, 'index'])->name('sales');

    // Earnings + payouts (MASTER §16) and read-only view of disputes raised
    // against this vendor's orders (MASTER §17). All scoped to this vendor.
    Route::get('/payouts', [\App\Http\Controllers\Vendor\PayoutController::class, 'index'])->name('payouts.index');
    Route::post('/payouts', [\App\Http\Controllers\Vendor\PayoutController::class, 'store'])->name('payouts.store');
    Route::get('/disputes', [\App\Http\Controllers\Vendor\DisputeController::class, 'index'])->name('disputes.index');

    // Vendor profile (display name, public bio, default payout account).
    Route::get('/profile', [\App\Http\Controllers\Vendor\ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [\App\Http\Controllers\Vendor\ProfileController::class, 'update'])->name('profile.update');
});

// Admin, gated to role=admin only. This is the one area where real provider
// names (SMSPool / Get A Text) are shown, via Provider::adminLabel().
Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Admin\DashboardController::class, 'index'])->name('dashboard');

    Route::get('/settings', [\App\Http\Controllers\Admin\SettingController::class, 'edit'])->name('settings.edit');
    Route::put('/settings', [\App\Http\Controllers\Admin\SettingController::class, 'update'])->name('settings.update');
    Route::post('/settings/test-connection/transactpay', [\App\Http\Controllers\Admin\SettingController::class, 'testTransactPay'])->name('settings.test-connection.transactpay');
    Route::post('/settings/test-connection/nowpayments', [\App\Http\Controllers\Admin\SettingController::class, 'testNowPayments'])->name('settings.test-connection.nowpayments');
    Route::get('/emails', [\App\Http\Controllers\Admin\EmailTemplateController::class, 'index'])->name('emails.index');
    Route::put('/emails/{key}', [\App\Http\Controllers\Admin\EmailTemplateController::class, 'update'])->name('emails.update');
    Route::post('/emails/{key}/reset', [\App\Http\Controllers\Admin\EmailTemplateController::class, 'reset'])->name('emails.reset');

    Route::get('/reports', [\App\Http\Controllers\Admin\ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/{provider}', [\App\Http\Controllers\Admin\ReportController::class, 'show'])->name('reports.show');
    Route::get('/analytics', [\App\Http\Controllers\Admin\AnalyticsController::class, 'index'])->name('analytics.index');
    Route::get('/analytics/esim', [\App\Http\Controllers\Admin\EsimAnalyticsController::class, 'index'])->name('analytics.esim');
    Route::get('/analytics/marketplace', [\App\Http\Controllers\Admin\MarketplaceAnalyticsController::class, 'index'])->name('analytics.marketplace');

    // Provider code-delivery performance (success/cancel rates, deprioritisation).
    Route::get('/provider-performance', [\App\Http\Controllers\Admin\ProviderPerformanceController::class, 'index'])->name('provider-performance.index');
    Route::post('/provider-performance/refresh', [\App\Http\Controllers\Admin\ProviderPerformanceController::class, 'refresh'])->name('provider-performance.refresh');
    Route::post('/provider-performance/clear-failures', [\App\Http\Controllers\Admin\ProviderPerformanceController::class, 'clearFailures'])->name('provider-performance.clear-failures');
    Route::post('/provider-performance/{provider}/toggle-pause', [\App\Http\Controllers\Admin\ProviderPerformanceController::class, 'togglePause'])->name('provider-performance.toggle-pause');

    Route::get('/rentals', [\App\Http\Controllers\Admin\RentalController::class, 'index'])->name('rentals.index');
    Route::get('/rentals/{order}', [\App\Http\Controllers\Admin\RentalController::class, 'show'])->name('rentals.show');
    Route::post('/rentals/{order}/cancel', [\App\Http\Controllers\Admin\RentalController::class, 'cancel'])->name('rentals.cancel');

    Route::get('/users', [\App\Http\Controllers\Admin\UserController::class, 'index'])->name('users.index');
    Route::get('/users/{user}', [\App\Http\Controllers\Admin\UserController::class, 'show'])->name('users.show');
    Route::post('/users/{user}/adjust', [\App\Http\Controllers\Admin\UserController::class, 'adjustBalance'])->name('users.adjust');
    // Approve a customer's deletion request (de-identify + ban), or dismiss it.
    Route::post('/users/{user}/approve-deletion', [\App\Http\Controllers\Admin\UserController::class, 'approveDeletion'])->name('users.approve-deletion');
    Route::post('/users/{user}/dismiss-deletion', [\App\Http\Controllers\Admin\UserController::class, 'dismissDeletion'])->name('users.dismiss-deletion');
    Route::delete('/users/{user}', [\App\Http\Controllers\Admin\UserController::class, 'destroy'])->name('users.destroy');

    Route::get('/services', [\App\Http\Controllers\Admin\ServiceController::class, 'index'])->name('services.index');
    Route::post('/services/bulk/confirm', [\App\Http\Controllers\Admin\ServiceController::class, 'bulkConfirm'])->name('services.bulk.confirm');
    Route::post('/services/bulk/apply', [\App\Http\Controllers\Admin\ServiceController::class, 'bulkApply'])->name('services.bulk.apply');
    // Unified-catalogue mapping: auto-group all services into canonical
    // services, and hand-correct one service's canonical link.
    Route::post('/services/auto-map', [\App\Http\Controllers\Admin\ServiceController::class, 'autoMap'])->name('services.auto-map');
    // On-demand catalogue sync: pull a provider's latest services/prices.
    Route::post('/services/sync', [\App\Http\Controllers\Admin\ServiceController::class, 'sync'])->name('services.sync');
    Route::post('/services/{service}/canonical', [\App\Http\Controllers\Admin\ServiceController::class, 'remapCanonical'])->name('services.canonical');
    Route::get('/services/{service}/edit', [\App\Http\Controllers\Admin\ServiceController::class, 'edit'])->name('services.edit');
    Route::put('/services/{service}', [\App\Http\Controllers\Admin\ServiceController::class, 'update'])->name('services.update');

    Route::get('/deposits', [\App\Http\Controllers\Admin\DepositController::class, 'index'])->name('deposits.index');
    Route::post('/deposits/bulk/confirm', [\App\Http\Controllers\Admin\DepositController::class, 'bulkConfirm'])->name('deposits.bulk.confirm');
    Route::post('/deposits/bulk/apply', [\App\Http\Controllers\Admin\DepositController::class, 'bulkApply'])->name('deposits.bulk.apply');
    Route::post('/deposits/{deposit}/verify', [\App\Http\Controllers\Admin\DepositController::class, 'verify'])->name('deposits.verify');
    // Manual bank-transfer review: approve credits the wallet, reject closes it.
    Route::post('/deposits/{deposit}/approve', [\App\Http\Controllers\Admin\DepositController::class, 'approve'])->name('deposits.approve');
    Route::post('/deposits/{deposit}/reject', [\App\Http\Controllers\Admin\DepositController::class, 'reject'])->name('deposits.reject');

    Route::get('/transactions', [\App\Http\Controllers\Admin\TransactionController::class, 'index'])->name('transactions.index');

    Route::get('/announcement', [\App\Http\Controllers\Admin\AnnouncementController::class, 'edit'])->name('announcement.edit');
    Route::put('/announcement', [\App\Http\Controllers\Admin\AnnouncementController::class, 'update'])->name('announcement.update');

    // Promo banner shown on Buy a Number (heading/body/button + on-off toggle).
    Route::get('/advert', [\App\Http\Controllers\Admin\AdvertController::class, 'edit'])->name('advert.edit');
    Route::put('/advert', [\App\Http\Controllers\Admin\AdvertController::class, 'update'])->name('advert.update');

    // Wholesale reselling: connect API, sync catalogue, allowlist + import.
    Route::get('/wholesale', [\App\Http\Controllers\Admin\WholesaleController::class, 'index'])->name('wholesale.index');
    Route::post('/wholesale/key', [\App\Http\Controllers\Admin\WholesaleController::class, 'saveKey'])->name('wholesale.key');
    Route::post('/wholesale/sync', [\App\Http\Controllers\Admin\WholesaleController::class, 'sync'])->name('wholesale.sync');
    Route::post('/wholesale/balance', [\App\Http\Controllers\Admin\WholesaleController::class, 'balance'])->name('wholesale.balance');
    Route::put('/wholesale/categories/{category}', [\App\Http\Controllers\Admin\WholesaleController::class, 'toggleCategory'])->name('wholesale.categories.toggle');
    Route::post('/wholesale/products/{product}/import', [\App\Http\Controllers\Admin\WholesaleController::class, 'import'])->name('wholesale.products.import');
    Route::delete('/wholesale/products/{product}/exclude', [\App\Http\Controllers\Admin\WholesaleController::class, 'exclude'])->name('wholesale.products.exclude');
    Route::post('/wholesale/products/{product}/unexclude', [\App\Http\Controllers\Admin\WholesaleController::class, 'unexclude'])->name('wholesale.products.unexclude');

    Route::get('/newsletter', [\App\Http\Controllers\Admin\NewsletterController::class, 'index'])->name('newsletter.index');
    Route::get('/newsletter/export', [\App\Http\Controllers\Admin\NewsletterController::class, 'export'])->name('newsletter.export');

    Route::get('/readiness', [\App\Http\Controllers\Admin\ReadinessController::class, 'index'])->name('readiness.index');
    Route::post('/readiness/check-providers', [\App\Http\Controllers\Admin\ReadinessController::class, 'checkProviders'])->name('readiness.check-providers');

    // SMS API reseller accounts / keys (admin oversight of Phase 8).
    Route::get('/api-clients', [\App\Http\Controllers\Admin\ApiKeyController::class, 'index'])->name('api-clients.index');
    Route::post('/api-clients', [\App\Http\Controllers\Admin\ApiKeyController::class, 'store'])->name('api-clients.store');
    Route::delete('/api-clients/{apiKey}', [\App\Http\Controllers\Admin\ApiKeyController::class, 'destroy'])->name('api-clients.revoke');
    Route::delete('/api-clients/{apiKey}/delete', [\App\Http\Controllers\Admin\ApiKeyController::class, 'delete'])->name('api-clients.delete');

    // eSIM marketplace admin (the only place real eSIM provider names show).
    Route::get('/esim/providers', [\App\Http\Controllers\Admin\EsimProviderController::class, 'index'])->name('esim.providers.index');
    Route::post('/esim/providers/sync', [\App\Http\Controllers\Admin\EsimProviderController::class, 'sync'])->name('esim.providers.sync');
    Route::get('/esim/plans', [\App\Http\Controllers\Admin\EsimPlanController::class, 'index'])->name('esim.plans.index');
    Route::post('/esim/plans/bulk', [\App\Http\Controllers\Admin\EsimPlanController::class, 'bulk'])->name('esim.plans.bulk');
    Route::put('/esim/plans/{plan}', [\App\Http\Controllers\Admin\EsimPlanController::class, 'update'])->name('esim.plans.update');
    Route::get('/esim/orders', [\App\Http\Controllers\Admin\EsimOrderController::class, 'index'])->name('esim.orders.index');
    Route::get('/esim/orders/{order}', [\App\Http\Controllers\Admin\EsimOrderController::class, 'show'])->name('esim.orders.show');

    // Marketplace admin (Phase 1): vendor vetting + admin-controlled categories.
    Route::get('/vendors/applications', [\App\Http\Controllers\Admin\VendorApplicationController::class, 'index'])->name('vendors.applications');
    Route::post('/vendors/applications/{application}/approve', [\App\Http\Controllers\Admin\VendorApplicationController::class, 'approve'])->name('vendors.approve');
    Route::post('/vendors/applications/{application}/reject', [\App\Http\Controllers\Admin\VendorApplicationController::class, 'reject'])->name('vendors.reject');
    Route::get('/marketplace/categories', [\App\Http\Controllers\Admin\MarketplaceCategoryController::class, 'index'])->name('marketplace.categories.index');
    Route::post('/marketplace/categories', [\App\Http\Controllers\Admin\MarketplaceCategoryController::class, 'store'])->name('marketplace.categories.store');
    Route::put('/marketplace/categories/{category}', [\App\Http\Controllers\Admin\MarketplaceCategoryController::class, 'update'])->name('marketplace.categories.update');
    Route::delete('/marketplace/categories/{category}', [\App\Http\Controllers\Admin\MarketplaceCategoryController::class, 'destroy'])->name('marketplace.categories.destroy');

    // Marketplace financials (Phase 2): dispute resolution + vendor payouts.
    Route::get('/marketplace/disputes', [\App\Http\Controllers\Admin\DisputeController::class, 'index'])->name('marketplace.disputes.index');
    Route::post('/marketplace/disputes/{dispute}/review', [\App\Http\Controllers\Admin\DisputeController::class, 'review'])->name('marketplace.disputes.review');
    Route::post('/marketplace/disputes/{dispute}/resolve', [\App\Http\Controllers\Admin\DisputeController::class, 'resolve'])->name('marketplace.disputes.resolve');
    Route::get('/marketplace/payouts', [\App\Http\Controllers\Admin\PayoutController::class, 'index'])->name('marketplace.payouts.index');
    Route::post('/marketplace/payouts/{payout}/paid', [\App\Http\Controllers\Admin\PayoutController::class, 'markPaid'])->name('marketplace.payouts.paid');
    Route::post('/marketplace/payouts/{payout}/reject', [\App\Http\Controllers\Admin\PayoutController::class, 'reject'])->name('marketplace.payouts.reject');

    // Product moderation + management: approve/reject before live, edit, delete.
    // Admin order investigation (read-only): buyer, source, delivered credentials.
    Route::get('/marketplace/orders', [\App\Http\Controllers\Admin\MarketplaceOrderController::class, 'index'])->name('marketplace.orders.index');
    Route::get('/marketplace/orders/{order}', [\App\Http\Controllers\Admin\MarketplaceOrderController::class, 'show'])->name('marketplace.orders.show');

    Route::get('/marketplace/products', [\App\Http\Controllers\Admin\ProductController::class, 'index'])->name('marketplace.products.index');
    Route::get('/marketplace/products/{product}/edit', [\App\Http\Controllers\Admin\ProductController::class, 'edit'])->name('marketplace.products.edit');
    Route::put('/marketplace/products/{product}', [\App\Http\Controllers\Admin\ProductController::class, 'update'])->name('marketplace.products.update');
    Route::delete('/marketplace/products/{product}', [\App\Http\Controllers\Admin\ProductController::class, 'destroy'])->name('marketplace.products.destroy');
    Route::post('/marketplace/products/{product}/approve', [\App\Http\Controllers\Admin\ProductController::class, 'approve'])->name('marketplace.products.approve');
    Route::post('/marketplace/products/{product}/reject', [\App\Http\Controllers\Admin\ProductController::class, 'reject'])->name('marketplace.products.reject');

    // Vendor account management: edit + delete (revoke seller access).
    Route::get('/vendors', [\App\Http\Controllers\Admin\VendorController::class, 'index'])->name('vendors.index');
    Route::get('/vendors/{vendor}/edit', [\App\Http\Controllers\Admin\VendorController::class, 'edit'])->name('vendors.edit');
    Route::put('/vendors/{vendor}', [\App\Http\Controllers\Admin\VendorController::class, 'update'])->name('vendors.update');
    Route::delete('/vendors/{vendor}', [\App\Http\Controllers\Admin\VendorController::class, 'destroy'])->name('vendors.destroy');
});

require __DIR__.'/auth.php';
