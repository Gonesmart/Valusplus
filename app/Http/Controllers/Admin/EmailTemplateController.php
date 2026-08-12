<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\EmailTemplates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin-editable transactional email templates (subject + body). Overrides are
 * stored as Settings and rendered by the mailables through emails.template; an
 * empty override falls back to the shipped default in App\Support\EmailTemplates.
 */
class EmailTemplateController extends Controller
{
    public function index(): View
    {
        $templates = collect(EmailTemplates::all())->map(fn (array $def, string $key) => [
            'key' => $key,
            'label' => $def['label'],
            'description' => $def['description'],
            // Pre-format as "{{ name }}" here so the Blade view can echo them
            // directly (a literal {{ }} inside a Blade echo breaks the parser).
            'placeholders' => array_map(fn (string $p) => '{{ '.$p.' }}', $def['placeholders']),
            'subject' => EmailTemplates::rawSubject($key),
            'body' => EmailTemplates::rawBody($key),
        ])->values();

        return view('admin.emails.index', ['templates' => $templates]);
    }

    public function update(Request $request, string $key): RedirectResponse
    {
        abort_unless(EmailTemplates::exists($key), 404);

        $data = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        Setting::set("email_{$key}_subject", trim($data['subject']));
        Setting::set("email_{$key}_body", trim($data['body']));

        return back()->with('status', EmailTemplates::all()[$key]['label'].' email saved.');
    }

    public function reset(string $key): RedirectResponse
    {
        abort_unless(EmailTemplates::exists($key), 404);

        // Clearing the overrides makes rawSubject/rawBody fall back to defaults.
        Setting::set("email_{$key}_subject", '');
        Setting::set("email_{$key}_body", '');

        return back()->with('status', 'Reset to the default template.');
    }
}
