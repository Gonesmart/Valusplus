<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Self-serve API-key management for a reseller. The plaintext secret is shown
 * exactly once (flashed after creation); afterwards only its prefix/last-four
 * are ever visible. Revoking sets revoked_at (auth rejects revoked keys).
 */
class ApiKeyController extends Controller
{
    public function index(Request $request): View
    {
        return view('account.api-keys', [
            'keys' => $request->user()->apiKeys()->latest()->get(),
            'scopes' => ApiKey::SCOPES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['string', Rule::in(ApiKey::SCOPES)],
        ]);

        [, $secret] = ApiKey::issue($request->user(), $data['name'], $data['scopes']);

        return redirect()->route('account.api-keys.index')
            ->with('new_api_key', $secret)
            ->with('status', 'API key created. Copy it now, it will not be shown again.');
    }

    public function destroy(Request $request, ApiKey $apiKey): RedirectResponse
    {
        abort_if($apiKey->user_id !== $request->user()->id, 404);

        $apiKey->update(['revoked_at' => now()]);

        return redirect()->route('account.api-keys.index')->with('status', 'API key revoked.');
    }
}
