<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * `catalog:sync` is what the admin "Sync now" button spawns in the background:
 * it runs providers:sync, canonical-maps the new rows, and records a status the
 * panel reads back. Uses Http::fake so a test never touches a real provider.
 */
class CatalogSyncCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_syncs_maps_and_records_done_status(): void
    {
        Http::fake([
            'daisysms.io/stubs/handler_api.php*' => Http::response(json_encode([
                'ds' => ['cost' => 0.45, 'count' => 120, 'multi' => 1],
            ])),
        ]);

        $this->artisan('catalog:sync', ['provider' => 'daisy'])->assertSuccessful();

        $service = Service::where('provider', 'daisy')->sole();
        $this->assertFalse($service->is_active, 'Synced services must import inactive for review.');

        $status = json_decode((string) Setting::get('catalog_sync_status'), true);
        $this->assertSame('done', $status['state']);
    }

    public function test_it_records_failed_status_and_imports_nothing_on_bad_key(): void
    {
        Http::fake([
            'daisysms.io/stubs/handler_api.php*' => Http::response('BAD_KEY'),
        ]);

        $this->artisan('catalog:sync', ['provider' => 'daisy'])->assertFailed();

        $status = json_decode((string) Setting::get('catalog_sync_status'), true);
        $this->assertSame('failed', $status['state']);
        $this->assertSame(0, Service::where('provider', 'daisy')->count());
    }
}
