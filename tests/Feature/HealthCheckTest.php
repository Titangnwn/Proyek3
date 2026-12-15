<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_health_endpoint_returns_connected_status(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [
                    'app' => 'Bandung Siaga',
                    'database' => 'connected',
                ],
            ]);
    }

    public function test_web_root_serves_frontend_index_page(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $this->assertStringContainsString('Bandung Siaga', $response->baseResponse->getFile()->getContent());
    }
}
