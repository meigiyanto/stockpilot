<?php

namespace Tests\Feature;

use Tests\TestCase;

class ProxyHttpsAssetsTest extends TestCase
{
    public function test_assets_and_links_use_https_behind_a_trusted_proxy(): void
    {
        $response = $this->withHeaders([
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => 'contoh.trycloudflare.com',
            'X-Forwarded-For' => '203.0.113.10',
        ])->get('/');

        $response->assertOk()
            ->assertSee('https://contoh.trycloudflare.com/build/assets/', false)
            ->assertDontSee('http://contoh.trycloudflare.com/build/assets/', false)
            ->assertSee('https://contoh.trycloudflare.com/login', false);
    }

    public function test_plain_localhost_requests_stay_http(): void
    {
        $response = $this->get('http://localhost/');

        $response->assertOk()
            ->assertSee('http://localhost/build/assets/', false)
            ->assertDontSee('https://localhost/build/assets/', false);
    }
}
