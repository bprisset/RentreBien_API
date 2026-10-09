<?php

namespace App\Providers;

use App\Services\YeloService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class YeloProvider
{
    private const NEARBY_RADIUS_METERS = 500;

    private const CACHE_KEY = 'yelo:bikes-real-time';

    private const CACHE_TTL_SECONDS = 30;

    public function __construct(
        private readonly YeloService $yeloService,
    ) {}

    public function getStations(): array
    {
        [$stations, $updatedAt] = $this->fetchNormalizedStations();

        return [
            'updated_at' => $updatedAt,
            'stations' => $stations,
        ];
    }

    public function getNearbyStations(float $lat, float $lon): array
    {
        [$stations, $updatedAt] = $this->fetchNormalizedStations();

        return [
            'updated_at' => $updatedAt,
            'stations' => $this->yeloService->filterWithinRadius($stations, $lat, $lon, self::NEARBY_RADIUS_METERS),
        ];
    }

    public function findTripStations(
        float $departureLat,
        float $departureLon,
        float $arrivalLat,
        float $arrivalLon,
    ): array {
        [$stations] = $this->fetchNormalizedStations();

        return [
            'depart' => $this->yeloService->findClosestStationWithAvailableBike(
                $stations,
                $departureLat,
                $departureLon,
            ),
            'arrivee' => $this->yeloService->findClosestStationWithAvailableDock(
                $stations,
                $arrivalLat,
                $arrivalLon,
            ),
        ];
    }

    /**
     * @return array{0: Collection, 1: ?string}
     */
    private function fetchNormalizedStations(): array
    {
        if (empty(config('services.yelo.agglo_api_key'))) {
            Log::warning('Yelo: YELO_AGGLO_API_KEY is not configured, using the static GBFS feed.');

            return $this->fetchFromGbfs();
        }

        try {
            $stations = Cache::remember(self::CACHE_KEY, self::CACHE_TTL_SECONDS, fn () => $this->fetchRealtimeStations());

            return [
                $this->yeloService->normalizeRealtimeStations($stations),
                $this->yeloService->normalizeTimestamp($stations[0]['timestamp'] ?? null),
            ];
        } catch (RequestException|ConnectionException $exception) {
            Log::warning('Yelo: realtime API call failed, falling back to the static GBFS feed.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
                'status' => $exception instanceof RequestException ? $exception->response->status() : null,
            ]);

            return $this->fetchFromGbfs();
        }
    }

    /**
     * @return array{0: Collection, 1: ?string}
     */
    private function fetchFromGbfs(): array
    {
        $feed = $this->fetchGbfsFeed();

        return [
            $this->yeloService->normalizeGbfsStations($feed['data']['stations'] ?? []),
            $this->yeloService->normalizeTimestamp($feed['last_updated'] ?? null),
        ];
    }

    private function fetchRealtimeStations(): array
    {
        $feed = Http::withHeaders([
            'X-Cda-Lr-Api-Key' => config('services.yelo.agglo_api_key'),
        ])->get(config('services.yelo.agglo_api_url').'/bikes-real-time.json')->throw()->json();

        return $feed['network']['stations'] ?? [];
    }

    private function fetchGbfsFeed(): array
    {
        return Http::get(config('services.yelo.gbfs_url'))->throw()->json();
    }
}
