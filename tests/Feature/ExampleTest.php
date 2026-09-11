<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_root_returns_api_metadata(): void
    {
        $response = $this->get('/');

        $response
            ->assertOk()
            ->assertJson([
                'name' => 'RentreBien API',
                'status' => 'ok',
                'api' => '/api/health',
            ]);
    }

    public function test_api_health_route_returns_ok(): void
    {
        $response = $this->getJson('/api/health');

        $response
            ->assertOk()
            ->assertJson([
                'name' => 'RentreBien API',
                'status' => 'ok',
            ]);
    }

    public function test_api_root_returns_landing_page(): void
    {
        $response = $this->get('/api');

        $response
            ->assertOk()
            ->assertSee('RentreBien_API')
            ->assertHeader('Content-Type', 'text/html; charset=UTF-8');
    }
}
