<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAdvertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    public function rules(): array
    {
        return [
            // Hidden 0-field + checkbox, so this always arrives as '0'/'1'.
            'advert_enabled' => ['nullable', 'boolean'],
            'advert_heading' => ['nullable', 'string', 'max:120'],
            'advert_body' => ['nullable', 'string', 'max:300'],
            'advert_button_text' => ['nullable', 'string', 'max:40'],
            'advert_button_url' => ['nullable', 'url', 'max:2000'],
        ];
    }
}
