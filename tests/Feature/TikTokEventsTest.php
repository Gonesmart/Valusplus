<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Services\TikTokEvents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Server-side TikTok Events API sender. It must only fire when BOTH a Pixel ID
 * and an access token are configured, must hash PII, and must never throw.
 */
class TikTokEventsTest extends TestCase
{
    use RefreshDatabase;

    private function configure(): void
    {
        Setting::set('tiktok_pixel_id', 'PIXEL123');
        Setting::setSecret('tiktok_events_api_token', 'secret-token');
    }

    public function test_disabled_without_pixel_and_token(): void
    {
        Http::preventStrayRequests();

        $this->assertFalse(app(TikTokEvents::class)->enabled());
        $this->assertFalse(app(TikTokEvents::class)->track('CompleteRegistration', 'evt-1', ['email' => 'a@b.com']));
    }

    public function test_disabled_with_pixel_but_no_token(): void
    {
        Http::preventStrayRequests();
        Setting::set('tiktok_pixel_id', 'PIXEL123');

        $this->assertFalse(app(TikTokEvents::class)->enabled());
    }

    public function test_sends_a_hashed_deduplicated_event_when_configured(): void
    {
        $this->configure();

        Http::fake([
            'business-api.tiktok.com/*' => Http::response(['code' => 0, 'message' => 'OK'], 200),
        ]);

        $ok = app(TikTokEvents::class)->track('CompleteRegistration', 'evt-42', [
            'email' => 'User@Example.com ',
            'external_id' => '7',
            'ip' => '1.2.3.4',
            'user_agent' => 'UA',
            'url' => 'https://valusplus.online/register',
        ]);

        $this->assertTrue($ok);

        Http::assertSent(function ($request) {
            $body = $request->data();
            $data = $body['data'][0];

            return $request->hasHeader('Access-Token', 'secret-token')
                && $body['event_source_id'] === 'PIXEL123'
                && $data['event'] === 'CompleteRegistration'
                && $data['event_id'] === 'evt-42'
                // email lowercased + trimmed, then sha256, never sent in the clear.
                && $data['user']['email'] === hash('sha256', 'user@example.com')
                && $data['user']['external_id'] === hash('sha256', '7')
                && $data['user']['ip'] === '1.2.3.4';
        });
    }

    public function test_returns_false_and_does_not_throw_on_api_error(): void
    {
        $this->configure();

        Http::fake([
            'business-api.tiktok.com/*' => Http::response(['code' => 40000, 'message' => 'bad token'], 200),
        ]);

        $this->assertFalse(app(TikTokEvents::class)->track('CompleteRegistration', 'evt-9', ['email' => 'a@b.com']));
    }

    public function test_registration_flashes_a_shared_event_id_for_pixel_dedup(): void
    {
        Http::fake();

        $response = $this->post('/register', [
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $response->assertSessionHas('tiktok_track', 'CompleteRegistration');
        $this->assertNotEmpty(session('tiktok_event_id'));
    }
}
