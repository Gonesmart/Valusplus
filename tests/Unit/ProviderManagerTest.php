<?php

namespace Tests\Unit;

use App\Services\ProviderManager;
use App\Services\Providers\DaisyProvider;
use App\Services\Providers\FakeSmsProvider;
use App\Services\Providers\GetATextProvider;
use App\Services\Providers\HeroProvider;
use App\Services\Providers\SmsPoolProvider;
use InvalidArgumentException;
use Tests\TestCase;

class ProviderManagerTest extends TestCase
{
    public function test_resolves_smspool_driver(): void
    {
        $manager = $this->app->make(ProviderManager::class);

        $this->assertInstanceOf(SmsPoolProvider::class, $manager->driver('smspool'));
    }

    public function test_resolves_getatext_driver(): void
    {
        $manager = $this->app->make(ProviderManager::class);

        $this->assertInstanceOf(GetATextProvider::class, $manager->driver('getatext'));
    }

    public function test_resolves_daisy_driver(): void
    {
        $manager = $this->app->make(ProviderManager::class);

        $this->assertInstanceOf(DaisyProvider::class, $manager->driver('daisy'));
    }

    public function test_resolves_hero_driver(): void
    {
        $manager = $this->app->make(ProviderManager::class);

        $this->assertInstanceOf(HeroProvider::class, $manager->driver('hero'));
    }

    public function test_daisy_and_hero_resolve_to_the_fake_under_providers_fake(): void
    {
        config(['providers.daisy.class' => FakeSmsProvider::class, 'providers.hero.class' => FakeSmsProvider::class]);

        $manager = $this->app->make(ProviderManager::class);

        $this->assertInstanceOf(FakeSmsProvider::class, $manager->driver('daisy'));
        $this->assertInstanceOf(FakeSmsProvider::class, $manager->driver('hero'));
    }

    /**
     * The whole point of realDriver(): catalog sync must be able to pull a real,
     * priced catalog for the demo even while PROVIDERS_FAKE=true keeps every
     * purchase fake — sync is read-only, so it deliberately ignores the fake swap.
     */
    public function test_real_driver_resolves_the_real_class_even_when_the_fake_swap_is_active(): void
    {
        config(['providers.daisy.class' => FakeSmsProvider::class, 'providers.hero.class' => FakeSmsProvider::class]);

        $manager = $this->app->make(ProviderManager::class);

        $this->assertInstanceOf(DaisyProvider::class, $manager->realDriver('daisy'));
        $this->assertInstanceOf(HeroProvider::class, $manager->realDriver('hero'));
    }

    /**
     * SMSPool/Get A Text don't implement SupportsCatalogSync (no sync command for
     * them), but they DO have a real_class entry — used by providers:check for a
     * read-only health check against their real APIs, bypassing PROVIDERS_FAKE the
     * same way sync does. Distinct from catalog sync support entirely.
     */
    public function test_real_driver_resolves_smspool_and_getatext_for_the_health_check(): void
    {
        $manager = $this->app->make(ProviderManager::class);

        $this->assertInstanceOf(SmsPoolProvider::class, $manager->realDriver('smspool'));
        $this->assertInstanceOf(GetATextProvider::class, $manager->realDriver('getatext'));
    }

    public function test_real_driver_returns_null_for_an_unconfigured_provider(): void
    {
        $manager = $this->app->make(ProviderManager::class);

        $this->assertNull($manager->realDriver('unknown-provider'));
    }

    public function test_caches_resolved_driver_instances(): void
    {
        $manager = $this->app->make(ProviderManager::class);

        $this->assertSame($manager->driver('smspool'), $manager->driver('smspool'));
    }

    public function test_throws_for_unknown_provider(): void
    {
        $manager = $this->app->make(ProviderManager::class);

        $this->expectException(InvalidArgumentException::class);

        $manager->driver('unknown-provider');
    }

    public function test_throws_for_disabled_provider(): void
    {
        config(['providers.smspool.enabled' => false]);

        $manager = $this->app->make(ProviderManager::class);

        $this->expectException(InvalidArgumentException::class);

        $manager->driver('smspool');
    }
}
