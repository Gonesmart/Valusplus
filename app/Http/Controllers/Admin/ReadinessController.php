<?php

namespace App\Http\Controllers\Admin;

use App\Contracts\SmsProviderInterface;
use App\Enums\Provider;
use App\Http\Controllers\Controller;
use App\Services\ProviderManager;
use App\Services\ReadinessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class ReadinessController extends Controller
{
    private const SMS_PROVIDERS = ['smspool', 'getatext', 'daisy', 'hero'];

    public function index(ReadinessService $readiness): View
    {
        return view('admin.readiness.index', [
            'groups' => $readiness->groups(),
            'verdict' => $readiness->verdict(),
            // Live results only exist right after the button is pressed.
            'providerResults' => session('provider_check_results'),
            'providerCheckedAt' => session('provider_checked_at'),
        ]);
    }

    /**
     * Deliberate, on-demand live health check against the REAL provider APIs,
     * read-only (getBalance only, the same call `providers:check` uses, never a
     * rent). Not automated or looped, it only runs when the admin clicks the
     * button. Doubles as the "upstream float funded" check, it surfaces each
     * provider's balance.
     */
    public function checkProviders(ProviderManager $providers): RedirectResponse
    {
        $results = [];

        foreach (self::SMS_PROVIDERS as $key) {
            $results[$key] = $this->checkOne($providers, $key);
        }

        return redirect()
            ->route('admin.readiness.index')
            ->with('provider_check_results', $results)
            ->with('provider_checked_at', now()->toDateTimeString());
    }

    /**
     * @return array{label:string,status:string,balance:?float,detail:string}
     */
    private function checkOne(ProviderManager $providers, string $key): array
    {
        $label = Provider::adminName($key);
        $provider = $providers->realDriver($key);

        if (! $provider instanceof SmsProviderInterface) {
            return ['label' => $label, 'status' => 'fail', 'balance' => null, 'detail' => 'Not configured.'];
        }

        try {
            $balance = $provider->getBalance();

            // Reconcile the out-of-funds alert with the live balance: a positive
            // balance clears it (e.g. right after a top-up); zero flags it.
            if ($balance > 0) {
                \App\Support\ProviderBalanceAlert::clear($key);
            } else {
                \App\Support\ProviderBalanceAlert::flagEmpty($key);
            }

            return [
                'label' => $label,
                'status' => $balance > 0 ? 'pass' : 'warn',
                'balance' => $balance,
                'detail' => $balance > 0
                    ? 'Authenticated. Float available.'
                    : 'Authenticated, but balance is $0.00, top up before selling.',
            ];
        } catch (Throwable $e) {
            return [
                'label' => $label,
                'status' => 'fail',
                'balance' => null,
                'detail' => Str::limit($e->getMessage(), 80),
            ];
        }
    }
}
