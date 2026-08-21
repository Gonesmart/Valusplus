<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The ad funnel (landing + its own login / register / legal pages) must stay
 * self-contained: minimal chrome, and never a link back to the full homepage
 * or its marketing footer. These pages carry the same POST endpoints and legal
 * content as the public ones, only the surrounding navigation differs.
 */
class FunnelIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_funnel_pages_use_funnel_chrome_not_the_homepage(): void
    {
        foreach (['get-started.login', 'get-started.register', 'get-started.terms', 'get-started.policy', 'get-started'] as $routeName) {
            $html = $this->get(route($routeName))->assertOk()->getContent();

            // Funnel footer links to the funnel legal pages.
            $this->assertStringContainsString(route('get-started.terms'), $html, "$routeName missing funnel footer");
            // The marketing footer markers must be absent.
            $this->assertStringNotContainsString('Get the latest', $html, "$routeName leaked the newsletter block");
            $this->assertStringNotContainsString('>Community<', $html, "$routeName leaked the marketing footer");
            // No link to the bare homepage.
            $this->assertStringNotContainsString('href="'.url('/').'"', $html, "$routeName linked the homepage");
        }
    }

    public function test_funnel_login_posts_to_the_real_login_endpoint(): void
    {
        // Same auth backend, so a form error returns and a success logs in.
        $this->get(route('get-started.login'))
            ->assertOk()
            ->assertSee('action="'.route('login').'"', false)
            ->assertSee(route('get-started.register'), false); // "Sign up" stays in funnel
    }

    public function test_funnel_register_posts_to_the_real_register_endpoint(): void
    {
        $this->get(route('get-started.register'))
            ->assertOk()
            ->assertSee('action="'.route('register').'"', false)
            ->assertSee(route('get-started.login'), false); // "Log in" stays in funnel
    }
}
