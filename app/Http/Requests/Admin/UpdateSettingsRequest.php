<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    public function rules(): array
    {
        return [
            'usd_ngn_rate' => ['required', 'numeric', 'min:1', 'max:100000'],
            'usd_ngn_buffer_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'default_markup_percentage' => ['required', 'numeric', 'min:0', 'max:1000'],
            // Ceiling multiplier for the max_price/maxPrice sent on every Daisy/Hero
            // rent call: cost × (1 + this/100). See OrderService::purchaseNumber().
            // Nullable (unlike the other rate fields) so existing settings-form
            // submissions that predate this field don't start failing validation.
            'provider_max_price_buffer_percent' => ['nullable', 'numeric', 'min:0', 'max:200'],
            'site_name' => ['required', 'string', 'max:255'],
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
        ];
    }
}
