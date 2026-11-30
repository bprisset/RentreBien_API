<?php

namespace App\Providers;

use App\Services\YeloService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class YeloProvider
{
    private const NEARBY_RADIUS_METERS = 500;

    private const CACHE_KEY = 'yelo:bikes-real-time';

    private const CACHE_TTL_SECONDS = 30;

    // Derniere reponse temps reel valide, servie si l'API temps reel echoue (pas d'expiration)
    private const LAST_KNOWN_CACHE_KEY = 'yelo:bikes-real-time:last-known';

    // L'API temps reel n'accepte qu'une requete par seconde (HTTP 429 au-dela)
    private const RATE_LIMIT_RETRY_DELAY_MILLISECONDS = 1100;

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
            $stations = Cache::remember(self::CACHE_KEY, self::CACHE_TTL_SECONDS, fn () => $this->fetchRealtimeStationsWithRetry());
        } catch (RequestException|ConnectionException $exception) {
            $stations = Cache::get(self::LAST_KNOWN_CACHE_KEY);

            Log::warning($stations !== null
                ? 'Yelo: realtime API call failed, serving the last known realtime data.'
                : 'Yelo: realtime API call failed, falling back to the static GBFS feed.', [
                    'exception' => $exception::class,
                    'message' => $exception->getMessage(),
                    'status' => $exception instanceof RequestException ? $exception->response->status() : null,
                ]);

            if ($stations === null) {
                return $this->fetchFromGbfs();
            }
        }

        return [
            $this->yeloService->normalizeRealtimeStations($stations),
            $this->yeloService->normalizeTimestamp($stations[0]['timestamp'] ?? null),
        ];
    }

    /**
     * @return array{0: Collection, 1: ?string}
     */
    private function fetchFromGbfs(): array
    {
        try {
            $feed = $this->fetchGbfsFeed();
        } catch (RequestException|ConnectionException $exception) {
            Log::error('Yelo: static GBFS feed unavailable, no bike data can be served.', [
                'exception' => $exception::class,
                'status' => $exception instanceof RequestException ? $exception->response->status() : null,
            ]);

            throw new HttpResponseException(response()->json([
                'message' => 'Les disponibilites des velos Yelo sont momentanement indisponibles.',
            ], 503));
        }

        return [
            $this->yeloService->normalizeGbfsStations($feed['data']['stations'] ?? []),
            $this->yeloService->normalizeTimestamp($feed['last_updated'] ?? null),
        ];
    }

    /**
     * Appelle l'API temps reel en reessayant une fois en cas de depassement de la limite de debit (429),
     * puis memorise la reponse comme derniere donnee connue.
     */
    private function fetchRealtimeStationsWithRetry(): array
    {
        try {
            $stations = $this->fetchRealtimeStations();
        } catch (RequestException $exception) {
            if ($exception->response->status() !== 429) {
                throw $exception;
            }

            usleep(self::RATE_LIMIT_RETRY_DELAY_MILLISECONDS * 1000);
            $stations = $this->fetchRealtimeStations();
        }

        Cache::forever(self::LAST_KNOWN_CACHE_KEY, $stations);

        return $stations;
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
