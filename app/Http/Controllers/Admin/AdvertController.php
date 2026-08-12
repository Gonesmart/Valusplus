<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateAdvertRequest;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Support\Advert;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * The "Advert" promo banner on Buy a Number: admin-editable heading, body,
 * button text + link, and an on/off toggle. All stored as Settings; see
 * App\Support\Advert for how the storefront reads them.
 */
class AdvertController extends Controller
{
    public function edit(): View
    {
        return view('admin.advert.edit', [
            'enabled' => Advert::enabled(),
            'heading' => Setting::get('advert_heading', ''),
            'body' => Setting::get('advert_body', ''),
            'buttonText' => Setting::get('advert_button_text', ''),
            'buttonUrl' => Setting::get('advert_button_url', ''),
            'defaults' => [
                'heading' => Advert::DEFAULT_HEADING,
                'body' => Advert::DEFAULT_BODY,
                'button_text' => Advert::DEFAULT_BUTTON_TEXT,
            ],
        ]);
    }

    public function update(UpdateAdvertRequest $request): RedirectResponse
    {
        $data = $request->validated();

        Setting::set('advert_enabled', $request->boolean('advert_enabled') ? '1' : '0');
        Setting::set('advert_heading', (string) ($data['advert_heading'] ?? ''));
        Setting::set('advert_body', (string) ($data['advert_body'] ?? ''));
        Setting::set('advert_button_text', (string) ($data['advert_button_text'] ?? ''));
        Setting::set('advert_button_url', (string) ($data['advert_button_url'] ?? ''));

        AuditLog::record($request->user(), 'advert.updated', $request->boolean('advert_enabled') ? 'shown' : 'hidden');

        return redirect()->route('admin.advert.edit')->with('status', 'Advert saved.');
    }
}
