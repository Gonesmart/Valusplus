<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Admin oversight of the public SMS API: every reseller's keys, issue a key on
 * a user's behalf, and revoke. Issue/revoke are audited. The plaintext secret
 * is surfaced exactly once after issuing (flashed), never stored.
 */
class ApiKeyController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->input('search');

        $keys = ApiKey::query()
            ->with('user')
            ->when($search, function ($q) use ($search) {
                $q->whereHas('user', fn ($u) => $u->where('email', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))
                    ->orWhere('name', 'like', "%{$search}%");
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.api-keys.index', [
            'keys' => $keys,
            'scopes' => ApiKey::SCOPES,
            'kpiTotal' => ApiKey::count(),
            'kpiActive' => ApiKey::whereNull('revoked_at')->count(),
            'kpiResellers' => ApiKey::whereNull('revoked_at')->distinct('user_id')->count('user_id'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'name' => ['required', 'string', 'max:100'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['string', Rule::in(ApiKey::SCOPES)],
        ]);

        $user = User::where('email', $data['email'])->first();

        if ($user === null) {
            return back()->withInput()->with('error', 'No user found with that email address.');
        }

        [, $secret] = ApiKey::issue($user, $data['name'], $data['scopes']);

        AuditLog::record($request->user(), 'api_key.issued', "For {$user->email}: {$data['name']}");

        return redirect()->route('admin.api-clients.index')
            ->with('new_api_key', $secret)
            ->with('new_api_key_owner', $user->email)
            ->with('status', 'API key issued. Copy it now, it will not be shown again.');
    }

    public function destroy(Request $request, ApiKey $apiKey): RedirectResponse
    {
        $apiKey->update(['revoked_at' => now()]);

        AuditLog::record($request->user(), 'api_key.revoked', "#{$apiKey->id} ({$apiKey->name}) for user #{$apiKey->user_id}");

        return redirect()->route('admin.api-clients.index')->with('status', 'API key revoked.');
    }

    /**
     * Permanently remove a key (unlike revoke, which keeps the row). The key
     * stops working either way; delete is for tidying the list.
     */
    public function delete(Request $request, ApiKey $apiKey): RedirectResponse
    {
        $desc = "#{$apiKey->id} ({$apiKey->name}) for user #{$apiKey->user_id}";
        $apiKey->delete();

        AuditLog::record($request->user(), 'api_key.deleted', $desc);

        return redirect()->route('admin.api-clients.index')->with('status', 'API key deleted.');
    }
}
