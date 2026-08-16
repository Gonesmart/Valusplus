<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The public "get your own reseller website" conversion landing page.
 */
class ResellerLandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_is_public_and_shows_the_offer_and_whatsapp_cta(): void
    {
        $this->get('/reseller')
            ->assertOk()
            ->assertSee('SMS', false)
            ->assertSee('₦300,000', false)
            ->assertSee('https://wa.link/w08po4', false)
            ->assertSee('Ofisms.com', false);
    }
}
