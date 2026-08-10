<?php

namespace App\Services\Esim;

use App\Contracts\EsimProviderInterface;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * Resolves an eSIM provider key ('esim_access' / 'esim_go') to its concrete
 * EsimProviderInterface implementation via config/esim.php. Mirrors
 * ProviderManager on the SMS side: nothing here hardcodes a provider name, so
 * adding a third provider is one class + one config entry.
 */
class EsimProviderManager
{
    /** @var array<string, EsimProviderInterface> */
    private array $resolved = [];

    public function __construct(private readonly Container $container) {}

    public function driver(string $name): EsimProviderInterface
    {
        if (isset($this->resolved[$name])) {
            return $this->resolved[$name];
        }

        $config = config("esim.{$name}");

        if (! $config || empty($config['enabled'])) {
            throw new InvalidArgumentException("eSIM provider [{$name}] is not configured or not enabled.");
        }

        /** @var EsimProviderInterface $provider */
        $provider = $this->container->make($config['class']);

        return $this->resolved[$name] = $provider;
    }

    /**
     * The REAL concrete class, bypassing the ESIM_FAKE swap. Read-only use only
     * (catalogue sync / balance), never a purchase. Returns null if the
     * provider has no real_class configured.
     */
    public function realDriver(string $name): ?EsimProviderInterface
    {
        $class = config("esim.{$name}.real_class");

        return $class ? $this->container->make($class) : null;
    }

    /**
     * Provider keys that are configured AND enabled, for iterating sync/health.
     *
     * @return array<int, string>
     */
    public function enabledKeys(): array
    {
        return collect(config('esim'))
            ->filter(fn ($cfg): bool => is_array($cfg) && ! empty($cfg['enabled']))
            ->keys()
            ->all();
    }
}
