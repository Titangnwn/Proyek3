<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class BmkgWeatherService
{
    public function getWeather(?string $adm4 = null): array
    {
        $code = $this->resolveAdm4($adm4);
        $freshKey = "bmkg_weather_fresh_{$code}";
        $staleKey = "bmkg_weather_stale_{$code}";

        $cached = Cache::get($freshKey);
        if (is_array($cached)) {
            $cached['meta']['is_cached'] = true;
            $cached['meta']['is_stale_fallback'] = false;

            return $cached;
        }

        try {
            $payload = $this->fetchFromBmkg($code);
            $normalized = $this->normalizePayload($payload, $code);

            $cacheTtl = max(60, (int) config('services.bmkg.cache_ttl', 1800));
            $staleTtl = max($cacheTtl, (int) config('services.bmkg.stale_ttl', 43200));

            Cache::put($freshKey, $normalized, now()->addSeconds($cacheTtl));
            Cache::put($staleKey, $normalized, now()->addSeconds($staleTtl));

            return $normalized;
        } catch (Throwable $exception) {
            $stale = Cache::get($staleKey);
            if (is_array($stale)) {
                $stale['meta']['is_cached'] = true;
                $stale['meta']['is_stale_fallback'] = true;
                $stale['meta']['notice'] = 'Layanan BMKG sedang tidak dapat diakses. Menampilkan data cache pembaruan terakhir.';

                return $stale;
            }

            throw new RuntimeException('Layanan prakiraan cuaca BMKG tidak dapat diakses saat ini.', 503, $exception);
        }
    }

    public function getForecast(?string $adm4 = null): array
    {
        $weather = $this->getWeather($adm4);

        return [
            'location' => $weather['location'],
            'forecasts' => $weather['forecasts'],
            'meta' => $weather['meta'],
        ];
    }

    private function resolveAdm4(?string $adm4): string
    {
        $candidate = trim((string) $adm4);
        if ($candidate !== '' && preg_match('/^\d{2}\.\d{2}\.\d{2}\.\d{4}$/', $candidate) === 1) {
            return $candidate;
        }

        return (string) config('services.bmkg.adm4', '32.73.19.1001');
    }

    private function fetchFromBmkg(string $adm4): array
    {
        $endpoint = (string) config('services.bmkg.endpoint', 'https://api.bmkg.go.id/publik/prakiraan-cuaca');
        $timeout = max(2, (int) config('services.bmkg.timeout', 10));

        $response = Http::timeout($timeout)
            ->acceptJson()
            ->withHeaders(['User-Agent' => 'BandungSiaga/1.0'])
            ->get($endpoint, ['adm4' => $adm4]);

        if (! $response->successful()) {
            throw new RuntimeException("BMKG HTTP status {$response->status()}");
        }

        $json = $response->json();
        if (! is_array($json) || empty($json['data'][0]['cuaca'])) {
            throw new RuntimeException('Struktur respons JSON BMKG tidak sesuai atau kosong.');
        }

        return $json;
    }

    private function normalizePayload(array $json, string $adm4): array
    {
        $lokasi = $json['lokasi'] ?? [];
        $cuacaDays = $json['data'][0]['cuaca'] ?? [];

        $slots = [];
        foreach ($cuacaDays as $daySlots) {
            if (! is_array($daySlots)) {
                continue;
            }
            foreach ($daySlots as $slot) {
                if (! is_array($slot)) {
                    continue;
                }
                $slots[] = $this->normalizeSlot($slot);
            }
        }

        if (empty($slots)) {
            throw new RuntimeException('Tidak ada data slot prakiraan cuaca dari BMKG.');
        }

        $nowJakarta = Carbon::now('Asia/Jakarta');
        $currentIndex = 0;

        foreach ($slots as $index => $slot) {
            $slotTime = $slot['local_datetime']
                ? Carbon::parse($slot['local_datetime'], 'Asia/Jakarta')
                : null;
            if ($slotTime && $slotTime->lessThanOrEqualTo($nowJakarta)) {
                $currentIndex = $index;
            }
        }

        $current = $slots[$currentIndex];
        $upcoming = array_slice($slots, $currentIndex, 5);
        $fetchedAt = $nowJakarta->toIso8601String();

        return [
            'location' => [
                'adm4' => $lokasi['adm4'] ?? $adm4,
                'province' => $lokasi['provinsi'] ?? null,
                'city' => $lokasi['kotkab'] ?? 'Kota Bandung',
                'district' => $lokasi['kecamatan'] ?? null,
                'village' => $lokasi['desa'] ?? null,
                'latitude' => isset($lokasi['lat']) ? (float) $lokasi['lat'] : null,
                'longitude' => isset($lokasi['lon']) ? (float) $lokasi['lon'] : null,
                'timezone' => $lokasi['timezone'] ?? 'Asia/Jakarta',
            ],
            'current' => $current,
            'upcoming' => $upcoming,
            'forecasts' => $slots,
            'meta' => [
                'source' => 'BMKG (Badan Meteorologi, Klimatologi, dan Geofisika)',
                'source_url' => 'https://data.bmkg.go.id/prakiraan-cuaca/',
                'data_type' => 'Prakiraan cuaca berkala (interval 3 jam), bukan pengukuran sensor real-time.',
                'analysis_date' => $current['analysis_date'],
                'fetched_at' => $fetchedAt,
                'is_cached' => false,
                'is_stale_fallback' => false,
                'notice' => null,
            ],
        ];
    }

    private function normalizeSlot(array $slot): array
    {
        $localDatetime = $slot['local_datetime'] ?? null;
        $timeLabel = '-';
        if ($localDatetime) {
            try {
                $timeLabel = Carbon::parse($localDatetime, 'Asia/Jakarta')->format('H.i');
            } catch (Throwable) {
                $timeLabel = '-';
            }
        }

        return [
            'datetime' => $slot['datetime'] ?? null,
            'local_datetime' => $localDatetime,
            'time_label' => $timeLabel,
            'temperature' => isset($slot['t']) && is_numeric($slot['t']) ? (float) $slot['t'] : null,
            'humidity' => isset($slot['hu']) && is_numeric($slot['hu']) ? (int) $slot['hu'] : null,
            'weather_code' => isset($slot['weather']) && is_numeric($slot['weather']) ? (int) $slot['weather'] : null,
            'condition' => $slot['weather_desc'] ?? null,
            'condition_en' => $slot['weather_desc_en'] ?? null,
            'wind_speed' => isset($slot['ws']) && is_numeric($slot['ws']) ? (float) $slot['ws'] : null,
            'wind_direction' => $slot['wd'] ?? null,
            'wind_degree' => isset($slot['wd_deg']) && is_numeric($slot['wd_deg']) ? (int) $slot['wd_deg'] : null,
            'cloud_cover' => isset($slot['tcc']) && is_numeric($slot['tcc']) ? (int) $slot['tcc'] : null,
            'precipitation' => isset($slot['tp']) && is_numeric($slot['tp']) ? (float) $slot['tp'] : null,
            'visibility' => $slot['vs_text'] ?? $slot['vs'] ?? null,
            'icon_url' => $slot['image'] ?? null,
            'analysis_date' => $slot['analysis_date'] ?? null,
        ];
    }
}
