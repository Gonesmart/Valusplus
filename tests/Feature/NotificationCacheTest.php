<?php

namespace Tests\Feature;

use App\Enums\DepositStatus;
use App\Models\Deposit;
use App\Models\User;
use App\Support\Notifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The notification feed is cached, but must NEVER store date OBJECTS: some cache
 * stores return them as incomplete objects and crash on the first method call
 * (this once took the whole site down). Times are cached as strings and
 * rehydrated to Carbon on read.
 */
class NotificationCacheTest extends TestCase
{
    use RefreshDatabase;

    private function userWithNotification(): User
    {
        $user = User::factory()->create();
        Deposit::create([
            'user_id' => $user->id, 'gateway' => 'manual', 'gateway_reference' => 'REF-'.uniqid(),
            'amount_ngn' => 5000, 'amount_usd' => 5, 'method' => 'bank_transfer',
            'status' => DepositStatus::Completed,
        ]);

        return $user;
    }

    public function test_feed_returns_carbon_times_but_caches_only_strings(): void
    {
        $user = $this->userWithNotification();

        $feed = Notifications::for($user);

        $this->assertGreaterThanOrEqual(1, $feed['count']);
        $this->assertInstanceOf(Carbon::class, $feed['items'][0]['time']);

        // The cached payload must be scalar-only, no objects that could come back
        // "incomplete" on the next request.
        $cached = Cache::get("chrome:notif:v2:{$user->id}");
        $this->assertIsArray($cached);
        foreach ($cached as $item) {
            $this->assertTrue($item['time'] === null || is_string($item['time']), 'Cached time must be a string, never an object.');
        }
    }

    public function test_second_call_hits_cache_and_still_works(): void
    {
        $user = $this->userWithNotification();

        Notifications::for($user);                 // populate
        $feed = Notifications::for($user);          // cache hit

        $this->assertGreaterThanOrEqual(1, $feed['count']);
        $this->assertInstanceOf(Carbon::class, $feed['items'][0]['time']);
    }
}
