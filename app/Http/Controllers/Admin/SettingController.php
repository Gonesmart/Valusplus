<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSettingsRequest;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\PaymentGateways\NowPaymentsService;
use App\Services\PaymentGateways\TransactPayService;
use App\Services\PricingCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

class SettingController extends Controller
{
    /**
     * API/secret keys stored encrypted in Settings. Maps the settings key to
     * the audit subject.
     *
     * @var array<string, string>
     */
    private const SECRET_KEYS = [
        'smspool_api_key', 'getatext_api_key', 'daisy_api_key', 'hero_api_key',
        'transactpay_public_key', 'transactpay_secret_key', 'transactpay_encryption_key',
        'nowpayments_api_key', 'nowpayments_ipn_secret',
        'esim_access_code', 'esim_access_secret', 'esim_go_api_key',
        'tiktok_events_api_token',
    ];

    public function __construct(private readonly PricingCalculator $pricing) {}

    public function edit(): View
    {
        return view('admin.settings.edit', [
            'siteName' => Setting::get('site_name', config('app.name')),
            'tiktokPixelId' => Setting::get('tiktok_pixel_id', ''),
            'snapchatPixelId' => Setting::get('snapchat_pixel_id', config('services.snapchat.pixel_id')),
            'tiktokEventsTokenHint' => Setting::maskedSecret('tiktok_events_api_token'),
            'usdNgnRate' => Setting::get('usd_ngn_rate', '0'),
            'buffer' => Setting::get('usd_ngn_buffer_percent', '0'),
            'markup' => Setting::get('default_markup_percentage', '0'),
            'minProfitNgn' => Setting::get('min_profit_ngn', '0'),
            // Manual bank-transfer rail: on/off + the account the customer pays
            // into (admin-editable). Shown to the customer, so never a gateway
            // name; these are the reseller's OWN bank details.
            'manualDepositEnabled' => (bool) (int) Setting::get('manual_deposit_enabled', 0),
            'manualBankName' => Setting::get('manual_bank_name', ''),
            'manualAccountNumber' => Setting::get('manual_account_number', ''),
            'manualAccountName' => Setting::get('manual_account_name', ''),
            'manualDepositInstructions' => Setting::get('manual_deposit_instructions', ''),
            // Reflect the saved value (config is hydrated from Settings in
            // AppServiceProvider, falling back to .env when unset).
            'supportTelegramUrl' => config('support.telegram'),
            'supportCommunityUrl' => config('support.community'),
            'maxPriceBuffer' => Setting::get('provider_max_price_buffer_percent', '25'),
            'effectiveRate' => $this->pricing->effectiveUsdNgnRate(),
            // Masked hints only, the real keys are never sent to the browser.
            'smspoolKeyHint' => Setting::maskedSecret('smspool_api_key'),
            'getatextKeyHint' => Setting::maskedSecret('getatext_api_key'),
            'daisyKeyHint' => Setting::maskedSecret('daisy_api_key'),
            'heroKeyHint' => Setting::maskedSecret('hero_api_key'),
            'transactpayPublicKeyHint' => Setting::maskedSecret('transactpay_public_key'),
            'transactpaySecretKeyHint' => Setting::maskedSecret('transactpay_secret_key'),
            'transactpayEncryptionKeyHint' => Setting::maskedSecret('transactpay_encryption_key'),
            'nowpaymentsApiKeyHint' => Setting::maskedSecret('nowpayments_api_key'),
            'nowpaymentsIpnSecretHint' => Setting::maskedSecret('nowpayments_ipn_secret'),
            // eSIM providers: master storefront toggle + per-provider enable +
            // encrypted credentials. Toggle states are read from config (which
            // AppServiceProvider hydrates from these same Settings).
            'esimEnabled' => (bool) config('esim.feature_enabled'),
            // eSIM "coming soon" holding state (read straight from Settings; the
            // storefront controller reads the same key live).
            'esimComingSoon' => (bool) (int) Setting::get('esim_coming_soon', 0),
            'esimAccessEnabled' => (bool) config('esim.esim_access.enabled'),
            'esimGoEnabled' => (bool) config('esim.esim_go.enabled'),
            'esimAccessCodeHint' => Setting::maskedSecret('esim_access_code'),
            'esimAccessSecretHint' => Setting::maskedSecret('esim_access_secret'),
            'esimGoApiKeyHint' => Setting::maskedSecret('esim_go_api_key'),
            // Marketplace go-live switch (hydrated from Setting the same way).
            'marketplaceEnabled' => (bool) config('marketplace.feature_enabled'),
            // Site-wide maintenance mode (read straight from Settings; the
            // CheckMaintenanceMode middleware reads the same key live).
            'maintenanceMode' => (bool) (int) Setting::get('maintenance_mode', 0),
            'maintenanceUnlockUrl' => route('login').'?unlock='.$this->maintenanceBypassToken(),
            'marketplaceVendorCount' => \App\Models\Vendor::where('status', \App\Enums\VendorStatus::Active)->count(),
            'marketplaceProductCount' => \App\Models\MarketplaceProduct::where('status', \App\Enums\ProductStatus::Active)->count(),
            // Webhook URLs are not secret, shown read-only + copyable. Hero has no
            // documented SMS webhook (poll only), so it has no entry here.
            'webhookUrls' => [
                ['label' => \App\Enums\Provider::SmsPool->adminLabel(), 'url' => route('webhooks.smspool')],
                ['label' => \App\Enums\Provider::GetAText->adminLabel(), 'url' => route('webhooks.getatext')],
                ['label' => \App\Enums\Provider::Daisy->adminLabel(), 'url' => route('webhooks.daisy')],
                ['label' => 'TransactPay', 'url' => route('webhooks.transactpay')],
                ['label' => 'NOWPayments (IPN)', 'url' => route('webhooks.nowpayments')],
                ['label' => \App\Enums\EsimProvider::EsimAccess->adminLabel(), 'url' => route('webhooks.esim-access')],
                ['label' => \App\Enums\EsimProvider::EsimGo->adminLabel(), 'url' => route('webhooks.esim-go')],
            ],
        ]);
    }

    /** The secret token that unlocks login while the site is in maintenance. */
    private function maintenanceBypassToken(): string
    {
        $token = (string) Setting::get('maintenance_bypass_token', '');
        if ($token === '') {
            $token = \Illuminate\Support\Str::random(40);
            Setting::set('maintenance_bypass_token', $token);
        }

        return $token;
    }

    public function update(UpdateSettingsRequest $request): RedirectResponse
    {
        $data = $request->validated();

        // Secrets are handled separately from the plain-settings loop below:
        // a blank field means "keep the existing key" (never blanks it), and a
        // non-blank field is stored ENCRYPTED via setSecret(), never the
        // plaintext Setting::set() path. Each change is audited (who/which/when,
        // never the value).
        foreach (self::SECRET_KEYS as $key) {
            $new = $data[$key] ?? null;
            unset($data[$key]);

            if ($new === null || trim($new) === '') {
                continue;
            }

            Setting::setSecret($key, trim($new));
            AuditLog::record($request->user(), 'provider_key.updated', $key);
        }

        foreach ($data as $key => $value) {
            Setting::set($key, (string) $value);
        }

        return redirect()->route('admin.settings.edit')->with('status', 'Settings saved.');
    }

    /**
     * Read-only: never creates an order, never moves money. Reports whether
     * the currently-saved TransactPay secret key authenticates.
     */
    public function testTransactPay(Request $request, TransactPayService $transactPay): RedirectResponse
    {
        try {
            $ok = $transactPay->testConnection();
        } catch (Throwable $e) {
            Log::warning('TransactPay test-connection failed', ['message' => $e->getMessage()]);

            return redirect()->route('admin.settings.edit')->with('error', 'TransactPay: could not reach the gateway. Please try again.');
        }

        return redirect()->route('admin.settings.edit')->with(
            $ok ? 'status' : 'error',
            $ok ? 'TransactPay: connection OK, the saved secret key is valid.' : 'TransactPay: connection failed, the saved secret key was rejected.',
        );
    }

    /**
     * Read-only: never creates a payment, never moves money. Reports whether
     * the currently-saved NOWPayments API key authenticates, and, on
     * failure, WHICH kind of failure via NowPaymentsService::lastFailureReason(),
     * so "no key saved yet" / "key rejected" / "gateway returned something
     * unexpected" show as three different messages instead of one generic one.
     */
    public function testNowPayments(Request $request, NowPaymentsService $nowPayments): RedirectResponse
    {
        try {
            $ok = $nowPayments->testConnection();
        } catch (Throwable $e) {
            Log::warning('NOWPayments test-connection failed', ['message' => $e->getMessage()]);

            return redirect()->route('admin.settings.edit')->with('error', 'NOWPayments: could not reach the gateway. Please try again.');
        }

        if ($ok) {
            return redirect()->route('admin.settings.edit')->with('status', 'NOWPayments: connection OK, the saved API key is valid.');
        }

        $message = match ($nowPayments->lastFailureReason()) {
            'not_configured' => 'NOWPayments: no API key is saved yet, enter one below and save before testing.',
            'invalid_response' => 'NOWPayments: connection failed, the gateway returned an unexpected response.',
            default => 'NOWPayments: connection failed, the saved API key was rejected.',
        };

        return redirect()->route('admin.settings.edit')->with('error', $message);
    }
}
