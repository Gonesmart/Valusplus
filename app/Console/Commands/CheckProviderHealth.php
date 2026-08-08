<?php

namespace App\Console\Commands;

use App\Contracts\SmsProviderInterface;
use App\Exceptions\Providers\ProviderApiException;
use App\Services\ProviderManager;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Read-only health check against the REAL API for all four providers (or a
 * subset), bypassing PROVIDERS_FAKE the same way providers:sync does — via
 * ProviderManager::realDriver(). Only calls getBalance()/getServices()/
 * getCountries(), all part of the shared SmsProviderInterface and all
 * documented as read-only lookups (no rent/purchase call anywhere in this
 * file). Safe to run against SMSPool/Get A Text's live, no-sandbox keys under
 * the same "a status/info poll is not a purchase" exception CLAUDE.md already
 * grants the webhook re-verify path — never automated/looped, always a single
 * deliberate manual run.
 */
class CheckProviderHealth extends Command
{
    protected $signature = 'providers:check {providers?* : Provider keys to check (default: all four)}';

    protected $description = 'Read-only health check (auth, balance, catalog) against the real provider APIs — never rents a number';

    private const ALL_PROVIDERS = ['smspool', 'getatext', 'daisy', 'hero'];

    public function handle(ProviderManager $providers): int
    {
        $keys = $this->argument('providers') ?: self::ALL_PROVIDERS;

        $this->warn('Calling the REAL provider APIs (read-only — getBalance/getServices/getCountries only, no purchases).');
        $this->newLine();

        $rows = [];
        $allOk = true;

        foreach ($keys as $key) {
            $result = $this->checkOne($providers, $key);
            $rows[] = $result;

            if ($result['Auth'] !== 'OK') {
                $allOk = false;
            }
        }

        $this->table(['Provider', 'Auth', 'Balance', 'Services', 'Countries'], $rows);

        return $allOk ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return array{Provider: string, Auth: string, Balance: string, Services: string, Countries: string}
     */
    private function checkOne(ProviderManager $providers, string $key): array
    {
        $provider = $providers->realDriver($key);

        if (! $provider instanceof SmsProviderInterface) {
            return ['Provider' => $key, 'Auth' => 'FAILED', 'Balance' => 'n/a', 'Services' => 'not configured', 'Countries' => 'n/a'];
        }

        $auth = 'OK';
        $balance = 'n/a';

        try {
            $balance = number_format($provider->getBalance(), 2);
        } catch (Throwable $e) {
            $auth = 'FAILED';
            $balance = $this->shortMessage($e);
        }

        $services = $this->countOrError(fn () => $provider->getServices()->count());
        $countries = $this->countOrError(fn () => $provider->getCountries()->count());

        if (! is_int($services) || ! is_int($countries)) {
            $auth = 'FAILED';
        }

        Log::info('providers.check', [
            'provider' => $key,
            'resolved_class' => $provider::class,
            'auth' => $auth,
            'balance' => $balance,
            'services' => $services,
            'countries' => $countries,
        ]);

        return [
            'Provider' => $key,
            'Auth' => $auth,
            'Balance' => $balance,
            'Services' => is_int($services) ? "{$services} row(s)" : $services,
            'Countries' => is_int($countries) ? "{$countries} row(s)" : $countries,
        ];
    }

    /**
     * @param  Closure(): int  $call
     */
    private function countOrError(Closure $call): int|string
    {
        try {
            return $call();
        } catch (Throwable $e) {
            return $this->shortMessage($e);
        }
    }

    private function shortMessage(Throwable $e): string
    {
        $message = $e instanceof ProviderApiException
            ? "{$e->sentinel}: {$e->getMessage()}"
            : $e->getMessage();

        return Str::limit($message, 60);
    }
}
