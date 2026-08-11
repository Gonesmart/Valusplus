<?php

namespace App\Services;

use App\Enums\Provider;
use App\Models\MarketplaceProduct;
use App\Models\Setting;
use App\Models\Vendor;
use App\Services\Providers\FakeSmsProvider;
use Illuminate\Support\Facades\File;

/**
 * Read-only launch-readiness diagnostics for the admin panel. Every method here
 * only READS config/settings/counts, or does a static file scan, never a
 * network call and never a mutation. The live provider balance check (which
 * DOES hit the real APIs, read-only, exactly like `providers:check`) lives on
 * the controller behind a deliberate button, not here.
 */
class ReadinessService
{
    /** SMS providers we resell, in display order. */
    private const SMS_PROVIDERS = ['smspool', 'getatext', 'daisy', 'hero'];

    public function __construct(private readonly PricingCalculator $pricing) {}

    /**
     * All passive checks, grouped for the view. Each check is:
     * ['label' => string, 'status' => pass|warn|fail|info, 'detail' => string].
     *
     * @return array<string, array<int, array{label:string,status:string,detail:string}>>
     */
    public function groups(): array
    {
        return [
            'Environment' => $this->environmentChecks(),
            'Pricing' => $this->pricingChecks(),
            'SMS providers' => $this->smsProviderChecks(),
            'Payments' => $this->paymentChecks(),
            'eSIM' => $this->esimChecks(),
            'Marketplace' => $this->marketplaceChecks(),
            'Provider masking' => $this->maskingChecks(),
        ];
    }

    /**
     * A single roll-up verdict for the header banner: fail if anything is a
     * hard blocker, warn if only soft items remain, else pass.
     */
    public function verdict(): string
    {
        $statuses = collect($this->groups())->flatten(1)->pluck('status');

        if ($statuses->contains('fail')) {
            return 'fail';
        }

        return $statuses->contains('warn') ? 'warn' : 'pass';
    }

    /** @return array<int, array{label:string,status:string,detail:string}> */
    private function environmentChecks(): array
    {
        $debug = (bool) config('app.debug');
        // Robust against env() caching: check the RESOLVED class, not the flag.
        $fake = config('providers.smspool.class') === FakeSmsProvider::class;
        $env = (string) config('app.env');

        return [
            [
                'label' => 'Debug mode off',
                'status' => $debug ? 'fail' : 'pass',
                'detail' => $debug
                    ? 'APP_DEBUG is ON, a stack trace can leak real supplier names. Set APP_DEBUG=false.'
                    : 'APP_DEBUG is off.',
            ],
            [
                'label' => 'Live providers (not demo)',
                'status' => $fake ? 'fail' : 'pass',
                'detail' => $fake
                    ? 'PROVIDERS_FAKE is ON, purchases are mocked. Turn it off to sell for real.'
                    : 'Real provider adapters are active.',
            ],
            [
                'label' => 'Environment',
                'status' => $env === 'production' ? 'pass' : 'info',
                'detail' => "APP_ENV = {$env}.",
            ],
        ];
    }

    /** @return array<int, array{label:string,status:string,detail:string}> */
    private function pricingChecks(): array
    {
        $rate = (float) $this->pricing->effectiveUsdNgnRate();
        $markup = (float) Setting::get('default_markup_percentage', '0');

        return [
            [
                'label' => 'USD → NGN rate set',
                'status' => $rate > 0 ? 'pass' : 'fail',
                'detail' => $rate > 0
                    ? 'Effective rate: ₦'.number_format($rate, 2).' per $1.'
                    : 'No exchange rate configured, every price would compute to ₦0. Set it in Settings.',
            ],
            [
                'label' => 'Default markup',
                'status' => $markup > 0 ? 'pass' : 'warn',
                'detail' => $markup > 0
                    ? "Selling at cost + {$markup}%."
                    : 'Markup is 0%, you would sell at cost with no profit. Set a default markup in Settings.',
            ],
        ];
    }

    /** @return array<int, array{label:string,status:string,detail:string}> */
    private function smsProviderChecks(): array
    {
        $checks = [];

        foreach (self::SMS_PROVIDERS as $key) {
            $hasKey = Setting::getSecret("{$key}_api_key") !== null;
            $enabled = (bool) config("providers.{$key}.enabled");
            $label = Provider::adminName($key);

            $checks[] = [
                'label' => $label,
                'status' => ($hasKey && $enabled) ? 'pass' : ($enabled ? 'fail' : 'info'),
                'detail' => ! $enabled
                    ? 'Disabled in config.'
                    : ($hasKey
                        ? 'API key stored. Use "Check providers now" to confirm it authenticates and is funded.'
                        : 'No API key saved. Add it in Settings before selling.'),
            ];
        }

        return $checks;
    }

    /** @return array<int, array{label:string,status:string,detail:string}> */
    private function paymentChecks(): array
    {
        $cryptoOn = config('services.nowpayments.crypto_deposits_enabled') === true;
        $npApi = Setting::getSecret('nowpayments_api_key') !== null;
        $npIpn = Setting::getSecret('nowpayments_ipn_secret') !== null;

        $tpKeys = collect(['transactpay_public_key', 'transactpay_secret_key', 'transactpay_encryption_key'])
            ->filter(fn ($k) => Setting::getSecret($k) !== null)
            ->count();

        $checks = [];

        if ($cryptoOn) {
            $checks[] = [
                'label' => 'NOWPayments (crypto)',
                'status' => ($npApi && $npIpn) ? 'pass' : 'fail',
                'detail' => ($npApi && $npIpn)
                    ? 'API key + IPN secret stored. Confirm the IPN URL is registered in the NOWPayments dashboard.'
                    : 'Crypto deposits are ON but '.(! $npApi ? 'the API key' : 'the IPN secret').' is missing.',
            ];
        } else {
            $checks[] = [
                'label' => 'NOWPayments (crypto)',
                'status' => 'info',
                'detail' => 'Crypto deposits are disabled (NOWPAYMENTS_CRYPTO_DEPOSITS_ENABLED).',
            ];
        }

        $checks[] = [
            'label' => 'TransactPay',
            'status' => $tpKeys === 3 ? 'pass' : ($tpKeys === 0 ? 'info' : 'warn'),
            'detail' => match ($tpKeys) {
                3 => 'All 3 keys stored. Confirm the webhook URL is registered in TransactPay.',
                0 => 'Not configured (optional if you only take crypto).',
                default => "Only {$tpKeys} of 3 keys stored, TransactPay will not work until all three are set.",
            },
        ];

        $checks[] = [
            'label' => 'Payment webhooks registered',
            'status' => 'info',
            'detail' => 'This cannot be verified from here, confirm each gateway\'s webhook URL is registered in its dashboard (see Settings).',
        ];

        return $checks;
    }

    /** @return array<int, array{label:string,status:string,detail:string}> */
    private function esimChecks(): array
    {
        if (! config('esim.feature_enabled')) {
            return [[
                'label' => 'eSIM storefront',
                'status' => 'info',
                'detail' => 'eSIM is turned off, skip these checks unless you are launching eSIM.',
            ]];
        }

        $accessOn = (bool) config('esim.esim_access.enabled');
        $goOn = (bool) config('esim.esim_go.enabled');
        $accessCreds = Setting::getSecret('esim_access_code') !== null && Setting::getSecret('esim_access_secret') !== null;
        $goKey = Setting::getSecret('esim_go_api_key') !== null;

        return [
            [
                'label' => 'eSIM Access',
                'status' => ! $accessOn ? 'info' : ($accessCreds ? 'pass' : 'fail'),
                'detail' => ! $accessOn
                    ? 'Disabled.'
                    : ($accessCreds ? 'Access code + secret stored.' : 'Enabled but credentials are missing.'),
            ],
            [
                'label' => 'eSIM Go',
                'status' => ! $goOn ? 'info' : ($goKey ? 'pass' : 'fail'),
                'detail' => ! $goOn
                    ? 'Disabled.'
                    : ($goKey ? 'API key stored.' : 'Enabled but the API key is missing.'),
            ],
        ];
    }

    /** @return array<int, array{label:string,status:string,detail:string}> */
    private function marketplaceChecks(): array
    {
        if (! config('marketplace.feature_enabled')) {
            return [[
                'label' => 'Marketplace',
                'status' => 'info',
                'detail' => 'Marketplace is turned off, you can launch SMS + eSIM first and flip it on later.',
            ]];
        }

        $vendors = Vendor::where('status', \App\Enums\VendorStatus::Active)->count();
        $products = MarketplaceProduct::where('status', \App\Enums\ProductStatus::Active)->count();

        return [
            [
                'label' => 'Approved vendors',
                'status' => $vendors > 0 ? 'pass' : 'warn',
                'detail' => $vendors > 0 ? "{$vendors} active vendor(s)." : 'No approved vendors yet, the storefront will be empty.',
            ],
            [
                'label' => 'Live products',
                'status' => $products > 0 ? 'pass' : 'warn',
                'detail' => $products > 0 ? "{$products} active product(s)." : 'No active products yet.',
            ],
        ];
    }

    /**
     * Static, heuristic masking scan: search every customer-facing Blade view
     * (everything under resources/views EXCEPT admin/) for a real supplier
     * identifier or the admin-only label helpers. A hit means a real name could
     * render to a customer. Complements (does not replace) the manual
     * view-source check.
     *
     * @return array<int, array{label:string,status:string,detail:string}>
     */
    private function maskingChecks(): array
    {
        $hits = $this->maskingScanHits();

        if ($hits === []) {
            return [[
                'label' => 'No supplier names in customer views',
                'status' => 'pass',
                'detail' => 'Scanned all non-admin Blade views, found no real provider identifiers.',
            ]];
        }

        return array_map(fn ($hit) => [
            'label' => 'Possible leak: '.$hit['file'],
            'status' => 'fail',
            'detail' => "Found \"{$hit['term']}\" in a customer-facing view.",
        ], $hits);
    }

    /**
     * @return array<int, array{file:string,term:string}>
     */
    public function maskingScanHits(): array
    {
        $viewRoot = resource_path('views');

        // Specific identifiers unlikely to appear innocently (deliberately NOT
        // bare "daisy"/"hero", which collide with normal copy/class names), plus
        // the admin-only real-name helpers.
        $terms = ['smspool', 'getatext', 'daisysms', 'hero-sms', '->adminLabel(', 'adminName('];

        $hits = [];

        foreach (File::allFiles($viewRoot) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $relative = str_replace('\\', '/', $file->getRelativePathname());

            // Admin views are the ONE place real names are allowed.
            if (str_starts_with($relative, 'admin/')) {
                continue;
            }

            $contents = strtolower($file->getContents());

            foreach ($terms as $term) {
                if (str_contains($contents, strtolower($term))) {
                    $hits[] = ['file' => $relative, 'term' => $term];
                }
            }
        }

        return $hits;
    }
}
