<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WeatherApiTest extends TestCase
{
    use RefreshDatabase;

    private function sampleBmkgPayload(): array
    {
        return [
            'lokasi' => [
                'adm4' => '32.73.19.1001',
                'provinsi' => 'Jawa Barat',
                'kotkab' => 'Kota Bandung',
                'kecamatan' => 'Sumur Bandung',
                'desa' => 'Braga',
                'lon' => 107.6085359146,
                'lat' => -6.9181204325,
                'timezone' => 'Asia/Jakarta',
            ],
            'data' => [
                [
                    'cuaca' => [
                        [
                            [
                                'datetime' => '2026-12-15T03:00:00Z',
                                't' => 27,
                                'tcc' => 92,
                                'tp' => 0.8,
                                'weather' => 3,
                                'weather_desc' => 'Berawan',
                                'weather_desc_en' => 'Mostly Cloudy',
                                'wd_deg' => 215,
                                'wd' => 'S',
                                'ws' => 3.3,
                                'hu' => 72,
                                'vs' => null,
                                'vs_text' => null,
                                'analysis_date' => '2026-12-15T00:00:00',
                                'image' => 'https://api-apps.bmkg.go.id/storage/icon/cuaca/berawan-am.svg',
                                'local_datetime' => '2026-12-15 10:00:00',
                            ],
                            [
                                'datetime' => '2026-12-15T06:00:00Z',
                                't' => 26,
                                'tcc' => 99,
                                'tp' => 3.9,
                                'weather' => 61,
                                'weather_desc' => 'Hujan Ringan',
                                'weather_desc_en' => 'Light Rain',
                                'wd_deg' => 229,
                                'wd' => 'SW',
                                'ws' => 6.6,
                                'hu' => 79,
                                'vs' => null,
                                'vs_text' => null,
                                'analysis_date' => '2026-12-15T00:00:00',
                                'image' => 'https://api-apps.bmkg.go.id/storage/icon/cuaca/hujan%20ringan-am.svg',
                                'local_datetime' => '2026-12-15 13:00:00',
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    public function test_weather_endpoint_fetches_caches_and_returns_bmkg_data(): void
    {
        Cache::flush();

        Http::fake([
            'api.bmkg.go.id/*' => Http::response($this->sampleBmkgPayload(), 200),
        ]);

        // First call hits BMKG
        $first = $this->getJson('/api/weather');
        $first->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.location.city', 'Kota Bandung')
            ->assertJsonPath('data.location.adm4', '32.73.19.1001')
            ->assertJsonPath('data.current.condition', 'Berawan')
            ->assertJsonPath('data.current.visibility', null)
            ->assertJsonPath('data.meta.is_cached', false);

        // Second call uses cache (no additional HTTP call)
        $second = $this->getJson('/api/weather');
        $second->assertOk()
            ->assertJsonPath('data.meta.is_cached', true)
            ->assertJsonPath('data.meta.is_stale_fallback', false);

        Http::assertSentCount(1);

        // Forecast endpoint works too
        $this->getJson('/api/weather/forecast')
            ->assertOk()
            ->assertJsonCount(2, 'data.forecasts');
    }

    public function test_weather_endpoint_uses_stale_cache_when_bmkg_fails(): void
    {
        Cache::flush();

        Http::fake([
            'api.bmkg.go.id/*' => Http::sequence()
                ->push($this->sampleBmkgPayload(), 200)
                ->push([], 503),
        ]);

        // Populate cache
        $this->getJson('/api/weather')->assertOk();

        // Simulate fresh cache expired while stale remains
        Cache::forget('bmkg_weather_fresh_32.73.19.1001');

        $fallback = $this->getJson('/api/weather');
        $fallback->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.meta.is_cached', true)
            ->assertJsonPath('data.meta.is_stale_fallback', true)
            ->assertJsonPath('data.current.condition', 'Berawan');
    }

    public function test_weather_endpoint_returns_503_without_fake_data_when_bmkg_fails_and_no_cache(): void
    {
        Cache::flush();

        Http::fake([
            'api.bmkg.go.id/*' => Http::response([], 503),
        ]);

        $this->getJson('/api/weather')
            ->assertStatus(503)
            ->assertJson([
                'success' => false,
                'data' => null,
            ]);
    }
}
