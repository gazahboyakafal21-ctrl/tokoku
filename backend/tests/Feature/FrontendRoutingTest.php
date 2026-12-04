<?php

namespace Tests\Feature;

use Tests\TestCase;

class FrontendRoutingTest extends TestCase
{
    public function test_marketplace_entry_and_client_routes_serve_the_react_application(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('<div id="root"></div>', false)
            ->assertSee('/marketplace/assets/', false);

        $this->get('/products')
            ->assertOk()
            ->assertSee('<div id="root"></div>', false);
    }

    public function test_api_requests_are_not_captured_by_the_frontend_fallback(): void
    {
        $this->getJson('/api/user')->assertUnauthorized();
    }
}
