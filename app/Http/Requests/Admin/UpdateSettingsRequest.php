<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    /**
     * Accept either a bare TikTok Pixel ID or the whole pixel snippet pasted in:
     * pull the ID out of a `ttq.load('...')` call when present, else just trim.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('tiktok_pixel_id')) {
            $raw = (string) $this->input('tiktok_pixel_id', '');
            if (preg_match('/ttq\.load\(\s*[\'"]([A-Za-z0-9]+)[\'"]/', $raw, $m)) {
                $this->merge(['tiktok_pixel_id' => $m[1]]);
            } else {
                $this->merge(['tiktok_pixel_id' => trim($raw)]);
            }
        }

        // Same convenience for Snapchat: accept the whole snippet and pull the
        // pixel ID out of snaptr('init', '...'), else just trim.
        if ($this->has('snapchat_pixel_id')) {
            $raw = (string) $this->input('snapchat_pixel_id', '');
            if (preg_match('/snaptr\(\s*[\'"]init[\'"]\s*,\s*[\'"]([A-Za-z0-9-]+)[\'"]/', $raw, $m)) {
                $this->merge(['snapchat_pixel_id' => $m[1]]);
            } else {
                $this->merge(['snapchat_pixel_id' => trim($raw)]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'usd_ngn_rate' => ['required', 'numeric', 'min:1', 'max:100000'],
            'usd_ngn_buffer_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'default_markup_percentage' => ['required', 'numeric', 'min:0', 'max:1000'],
            // Minimum profit (NGN) the buy waterfall must keep on a rental, else
            // it refuses that provider (and refunds if none qualify). 0 = off.
            'min_profit_ngn' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            // Ceiling multiplier for the max_price/maxPrice sent on every Daisy/Hero
            // rent call: cost × (1 + this/100). See OrderService::purchaseNumber().
            // Nullable (unlike the other rate fields) so existing settings-form
            // submissions that predate this field don't start failing validation.
            'provider_max_price_buffer_percent' => ['nullable', 'numeric', 'min:0', 'max:200'],
            'site_name' => ['required', 'string', 'max:255'],
            // TikTok Pixel ID for marketing analytics. Alphanumeric only (kept
            // safe to interpolate into the pixel <script>). Blank clears it.
            'tiktok_pixel_id' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9]*$/'],
            // Snapchat Pixel ID (a UUID: letters, digits, hyphens). Kept safe to
            // interpolate into the pixel <script>. Blank disables it.
            'snapchat_pixel_id' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9-]*$/'],
            // TikTok Events API access token, server-side conversion tracking.
            // Encrypted secret (blank keeps existing); never echoed back.
            'tiktok_events_api_token' => ['nullable', 'string', 'max:255'],
            // Support/community links shown in the footer, sidebar and account
            // menu. Nullable so either can be cleared; must be a valid URL when
            // set (e.g. a https://t.me/... Telegram link).
            'support_telegram_url' => ['nullable', 'url', 'max:255'],
            'support_community_url' => ['nullable', 'url', 'max:255'],
            // Provider API keys, optional (blank = keep existing). Stored
            // encrypted, never echoed back; see SettingController::update().
            'smspool_api_key' => ['nullable', 'string', 'max:255'],
            'getatext_api_key' => ['nullable', 'string', 'max:255'],
            'daisy_api_key' => ['nullable', 'string', 'max:255'],
            'hero_api_key' => ['nullable', 'string', 'max:255'],
            // Payment gateway keys, same blank-keeps-existing rule as above.
            'transactpay_public_key' => ['nullable', 'string', 'max:255'],
            'transactpay_secret_key' => ['nullable', 'string', 'max:255'],
            // Base64 <RSAKeyValue> XML blob (4096-bit modulus), confirmed 1016
            // chars for the real key, so max:255 would reject it; max:8000
            // leaves ~8x headroom.
            'transactpay_encryption_key' => ['nullable', 'string', 'max:8000'],
            'nowpayments_api_key' => ['nullable', 'string', 'max:255'],
            'nowpayments_ipn_secret' => ['nullable', 'string', 'max:255'],
            // eSIM storefront + provider toggles. Hidden 0-field + checkbox, so
            // these always arrive as '0'/'1'.
            'esim_enabled' => ['nullable', 'boolean'],
            'esim_coming_soon' => ['nullable', 'boolean'],
            'esim_access_enabled' => ['nullable', 'boolean'],
            'esim_go_enabled' => ['nullable', 'boolean'],
            // eSIM provider credentials, encrypted, blank keeps existing.
            'esim_access_code' => ['nullable', 'string', 'max:255'],
            'esim_access_secret' => ['nullable', 'string', 'max:255'],
            'esim_go_api_key' => ['nullable', 'string', 'max:255'],
            // Marketplace master go-live switch. Hidden 0-field + checkbox, so
            // it always arrives as '0'/'1'.
            'marketplace_enabled' => ['nullable', 'boolean'],
            // Site-wide maintenance mode. Hidden 0-field + checkbox → '0'/'1'.
            'maintenance_mode' => ['nullable', 'boolean'],
            // Manual bank-transfer deposit rail. Toggle is a hidden 0-field +
            // checkbox → '0'/'1'. The account fields are shown to customers, so
            // they're the reseller's own bank details, not a gateway.
            'manual_deposit_enabled' => ['nullable', 'boolean'],
            'manual_bank_name' => ['nullable', 'string', 'max:120'],
            'manual_account_number' => ['nullable', 'string', 'max:40'],
            'manual_account_name' => ['nullable', 'string', 'max:160'],
            'manual_deposit_instructions' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
