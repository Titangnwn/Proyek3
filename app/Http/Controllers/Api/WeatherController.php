<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\BmkgWeatherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class WeatherController extends Controller
{
    public function __construct(
        private readonly BmkgWeatherService $bmkgWeatherService
    ) {
    }

    public function current(Request $request): JsonResponse
    {
        try {
            $data = $this->bmkgWeatherService->getWeather($request->query('adm4'));

            return response()->json([
                'success' => true,
                'message' => $data['meta']['is_stale_fallback']
                    ? 'Data cuaca berasal dari cache terakhir BMKG.'
                    : 'Data prakiraan cuaca BMKG berhasil diambil.',
                'data' => [
                    'location' => $data['location'],
                    'current' => $data['current'],
                    'upcoming' => $data['upcoming'],
                    'meta' => $data['meta'],
                ],
            ]);
        } catch (RuntimeException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
                'data' => null,
            ], 503);
        }
    }

    public function forecast(Request $request): JsonResponse
    {
        try {
            $data = $this->bmkgWeatherService->getForecast($request->query('adm4'));

            return response()->json([
                'success' => true,
                'message' => $data['meta']['is_stale_fallback']
                    ? 'Data prakiraan berasal dari cache terakhir BMKG.'
                    : 'Data prakiraan cuaca BMKG berhasil diambil.',
                'data' => $data,
            ]);
        } catch (RuntimeException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
                'data' => null,
            ], 503);
        }
    }
}
