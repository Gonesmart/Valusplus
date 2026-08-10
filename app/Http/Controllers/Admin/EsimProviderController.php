<?php

namespace App\Http\Controllers\Admin;

use App\Enums\EsimProvider;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\EsimPlan;
use App\Models\Setting;
use App\Services\Esim\EsimProviderManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * Admin oversight of the eSIM upstreams. The ONLY place real provider names
 * appear (EsimProvider::adminLabel). Shows each provider's enabled state, our
 * balance, last catalogue sync, and plan counts, and spawns a detached
 * catalogue sync (same pattern as the SMS Services page: a synchronous sync
 * would 504 on a large catalogue, and there is no cron/queue worker).
 */
class EsimProviderController extends Controller
{
    public function __construct(private readonly EsimProviderManager $providers) {}

    public function index(): View
    {
        $rows = [];

        foreach (['esim_access', 'esim_go'] as $key) {
            $config = config("esim.{$key}");

            $balance = null;
            $healthy = null;

            if (! empty($config['enabled'])) {
                try {
                    $balance = $this->providers->realDriver($key)?->getBalance();
                    $healthy = true;
                } catch (Throwable $e) {
                    report($e);
                    $healthy = false;
                }
            }

            $rows[] = [
                'key' => $key,
                'name' => EsimProvider::adminName($key),
                'enabled' => (bool) ($config['enabled'] ?? false),
                'base_url' => $config['base_url'] ?? '',
                'balance' => $balance,
                'healthy' => $healthy,
                'plans' => EsimPlan::where('provider', $key)->count(),
                'active_plans' => EsimPlan::where('provider', $key)->where('is_active', true)->count(),
            ];
        }

        return view('admin.esim.providers', [
            'rows' => $rows,
            'syncStatus' => $this->decodeStatus(Setting::get('esim_sync_status')),
            'featureEnabled' => (bool) config('esim.feature_enabled'),
        ]);
    }

    public function sync(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'provider' => ['required', Rule::in(['esim_access', 'esim_go'])],
        ]);

        $key = $validated['provider'];
        $label = EsimProvider::adminName($key);

        Setting::set('esim_sync_status', json_encode([
            'state' => 'running',
            'message' => "Syncing {$label}...",
            'at' => now()->toISOString(),
        ]));

        AuditLog::record($request->user(), 'esim.sync_started', "[{$label}]");

        $this->spawnSync($key);

        return redirect()->route('admin.esim.providers.index')->with(
            'status',
            "Sync started for {$label}. New plans import inactive and appear on the Plans page within a minute.",
        );
    }

    private function spawnSync(string $key): void
    {
        if (app()->runningUnitTests() || ! function_exists('exec')) {
            return;
        }

        $command = sprintf(
            '%s %s esim:sync %s >> %s 2>&1 &',
            escapeshellarg((string) config('catalog.php_cli_binary')),
            escapeshellarg(base_path('artisan')),
            escapeshellarg($key),
            escapeshellarg(storage_path('logs/esim-sync.log')),
        );

        exec($command);
    }

    /**
     * @return array{state: string, message: string, at: ?string}|null
     */
    private function decodeStatus(mixed $raw): ?array
    {
        if (! is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }
}
