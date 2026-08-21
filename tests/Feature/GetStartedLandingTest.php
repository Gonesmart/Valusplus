<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The /get-started page is the paid-advertising destination. Its only job is
 * ad -> here -> Create Your Account. It must render on the real domain, point
 * the primary CTA at the existing registration route and the secondary at
 * login, and keep its copy neutral (no sensitive use-case language) so it is
 * suitable as an ad landing page.
 */
class GetStartedLandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_renders_with_the_neutral_headline_and_ctas(): void
    {
        $this->get(route('get-started'))
            ->assertOk()
            ->assertSee('Your Digital Services,', false)
            ->assertSee('Create Your Account')
            // The funnel keeps signup/login inside itself (minimal chrome), so
            // the CTAs point at the funnel routes, not the plain auth routes.
            ->assertSee(route('get-started.register'), false)
            ->assertSee(route('get-started.login'), false);
    }

    public function test_it_avoids_sensitive_marketing_language(): void
    {
        $html = $this->get(route('get-started'))->getContent();

        foreach (['verification', 'verify', 'OTP', 'temporary number', 'WhatsApp', 'bypass', 'deposit', 'crypto'] as $term) {
            $this->assertStringNotContainsStringIgnoringCase($term, $html, "Landing page should not contain: {$term}");
        }
    }
}
