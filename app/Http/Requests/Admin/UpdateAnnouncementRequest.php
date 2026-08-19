<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAnnouncementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    public function rules(): array
    {
        // http/https only, blocks javascript:/data:/vbscript: URL-based XSS in
        // the button hrefs. The `url` rule alone is not enough: it accepts any
        // scheme with a valid authority, so the regex is load-bearing here.
        $safeUrl = ['nullable', 'string', 'max:2048', 'url', 'regex:/^https?:\/\//i'];

        return [
            'body' => ['nullable', 'string', 'max:2000'],
            'button_1_label' => ['nullable', 'string', 'max:40', 'required_with:button_1_url'],
            'button_1_url' => [...$safeUrl, 'required_with:button_1_label'],
            'button_2_label' => ['nullable', 'string', 'max:40', 'required_with:button_2_url'],
            'button_2_url' => [...$safeUrl, 'required_with:button_2_label'],
            'is_active' => ['nullable', 'boolean'],
            // Consent gate: when on, the customer must tick a box before the
            // popup can be closed. consent_text is the box's label (optional).
            'require_consent' => ['nullable', 'boolean'],
            'consent_text' => ['nullable', 'string', 'max:255'],
        ];
    }
}
