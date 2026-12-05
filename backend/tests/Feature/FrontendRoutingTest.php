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

    public function test_legacy_root_asset_urls_serve_the_production_javascript_bundle(): void
    {
        $index = file_get_contents(public_path('marketplace/index.html'));
        preg_match('/src="\/marketplace\/assets\/(index-[^"]+\.js)"/', $index, $matches);

        $this->assertNotEmpty($matches[1] ?? null);

        $this->get('/assets/'.$matches[1])
            ->assertOk()
            ->assertHeader('content-type', 'application/javascript')
            ->assertHeader('cache-control', 'immutable, max-age=31536000, public');
    }

    public function test_stale_root_asset_urls_serve_current_bundle_instead_of_html_fallback(): void
    {
        $this->get('/assets/index-stale-hash.js')
            ->assertOk()
            ->assertHeader('content-type', 'application/javascript')
            ->assertHeader('cache-control', 'must-revalidate, no-cache, no-store, public');
    }

    public function test_marketplace_asset_urls_serve_current_and_stale_bundles_without_html_fallback(): void
    {
        $index = file_get_contents(public_path('marketplace/index.html'));
        preg_match('/src="\/marketplace\/assets\/(index-[^"]+\.js)"/', $index, $matches);

        $this->assertNotEmpty($matches[1] ?? null);

        $this->get('/marketplace/assets/'.$matches[1])
            ->assertOk()
            ->assertHeader('content-type', 'application/javascript')
            ->assertHeader('cache-control', 'immutable, max-age=31536000, public');

        $this->get('/marketplace/assets/index-stale-hash.js')
            ->assertOk()
            ->assertHeader('content-type', 'application/javascript')
            ->assertHeader('cache-control', 'must-revalidate, no-cache, no-store, public');

        $this->get('/marketplace/assets/missing-file.js')
            ->assertNotFound();
    }

    public function test_marketplace_icons_and_public_storage_files_are_served_without_forbidden_errors(): void
    {
        $this->get('/favicon.svg')->assertOk();
        $this->get('/icons.svg')->assertOk();
        $this->get('/marketplace/favicon.svg')->assertOk();
        $this->get('/marketplace/icons.svg')->assertOk();
        $this->get('/storage/nonexistent-audit-image.png')->assertNotFound();

        $relativePath = 'audit-routing-check.txt';
        $fullPath = storage_path('app/public/'.$relativePath);
        file_put_contents($fullPath, 'ok');

        try {
            $this->get('/storage/'.$relativePath)
                ->assertOk();
        } finally {
            @unlink($fullPath);
        }
    }
}
