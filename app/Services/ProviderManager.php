<?php

namespace App\Services;

use App\Contracts\SmsProviderInterface;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * Resolves a provider key ('smspool', 'getatext', ...) to its concrete
 * SmsProviderInterface implementation via config/providers.php. Nothing in
 * this class hardcodes a provider name — adding a third provider later means
 * adding one class + one config entry, never touching this file.
 */
class ProviderManager
{
    /** @var array<string, SmsProviderInterface> */
    private array $resolved = [];

    public function __construct(private readonly Container $container) {}

    public function driver(string $name): SmsProviderInterface
    {
        if (isset($this->resolved[$name])) {
            return $this->resolved[$name];
        }

        $config = config("providers.{$name}");

        if (! $config || empty($config['enabled'])) {
            throw new InvalidArgumentException("Provider [{$name}] is not configured or not enabled.");
        }

        /** @var SmsProviderInterface $provider */
        $provider = $this->container->make($config['class']);

        return $this->resolved[$name] = $provider;
    }

    /**
     * Resolves the REAL concrete class, bypassing the PROVIDERS_FAKE swap that
     * driver() applies. Only for read-only, non-money-moving operations — today
     * that's catalog sync (SupportsCatalogSync), never purchaseNumber(). Returns
     * null if the provider has no `real_class` configured (SMSPool/Get A Text
     * don't — they have no sync command). Not cached; sync is a one-shot CLI run.
     */
    public function realDriver(string $name): ?SmsProviderInterface
    {
        $class = config("providers.{$name}.real_class");

        return $class ? $this->container->make($class) : null;
    }
}
