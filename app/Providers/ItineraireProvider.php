<?php

namespace App\Providers;

use App\Services\ItineraireService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ItineraireProvider
{
    public const PROFIL_BUS = 'bus';

    public const PROFIL_BIKE = 'bike';

    public const DEFAULT_PROFIL = 'foot-walking';

    // Profil de l'API => profil openrouteservice
    public const ORS_PROFILS = [
        'foot-walking' => 'foot-walking',
        'cycling' => 'cycling-regular',
    ];

    private const TIMEOUT_SECONDS = 10;

    public function __construct(
        private readonly ItineraireService $itineraireService,
        private readonly BusProvider $busProvider,
        private readonly YeloProvider $yeloProvider,
    ) {}

    public static function profils(): array
    {
        return [...array_keys(self::ORS_PROFILS), self::PROFIL_BUS, self::PROFIL_BIKE];
    }

    public function getItineraire(array $depart, array $arrivee, string $profil): array
    {
        if ($profil === self::PROFIL_BUS) {
            return $this->getBusItineraire($depart, $arrivee);
        }

        if ($profil === self::PROFIL_BIKE) {
            return $this->getBikeItineraire($depart, $arrivee);
        }

        return [
            'profil' => $profil,
            ...$this->fetchRoute(self::ORS_PROFILS[$profil], $depart, $arrivee),
        ];
    }

    private function getBikeItineraire(array $depart, array $arrivee): array
    {
        $station = $this->yeloProvider->findClosestAvailableStation($arrivee['lat'], $arrivee['lon']);

        if ($station === null) {
            $this->fail(422, 'Aucune station Yelo ne dispose d\'une place libre.');
        }

        $stationCoordinates = [
            'lat' => (float) $station['lat'],
            'lon' => (float) $station['lon'],
        ];

        return $this->itineraireService->buildBikeItineraire(
            $this->fetchRoute('cycling-regular', $depart, $stationCoordinates),
            $station,
            $this->fetchRoute('foot-walking', $stationCoordinates, $arrivee),
        );
    }

    private function getBusItineraire(array $depart, array $arrivee): array
    {
        $bus = $this->busProvider->findDirectBus($depart['lat'], $depart['lon'], $arrivee['lat'], $arrivee['lon']);

        if ($bus === null) {
            $this->fail(422, 'Aucun bus direct trouve entre ces deux points.');
        }

        return $this->itineraireService->buildBusItineraire(
            $this->fetchRoute('foot-walking', $depart, $bus['arret_depart']),
            $bus,
            $this->fetchRoute('foot-walking', $bus['arret_arrivee'], $arrivee),
        );
    }

    /**
     * @param  array{lat: float, lon: float}  $from
     * @param  array{lat: float, lon: float}  $to
     */
    private function fetchRoute(string $orsProfil, array $from, array $to): array
    {
        if (empty(config('services.ors.api_key'))) {
            Log::warning('Itineraire: ORS_API_KEY is not configured.');

            $this->fail(503, 'Le calcul d\'itineraire est indisponible (cle openrouteservice manquante).');
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => config('services.ors.api_key'),
            ])->timeout(self::TIMEOUT_SECONDS)->post(config('services.ors.api_url')."/v2/directions/{$orsProfil}/geojson", [
                // openrouteservice attend les coordonnees au format [lon, lat]
                'coordinates' => [
                    [$from['lon'], $from['lat']],
                    [$to['lon'], $to['lat']],
                ],
                'instructions' => false,
            ])->throw()->json();
        } catch (RequestException|ConnectionException $exception) {
            $status = $exception instanceof RequestException ? $exception->response->status() : null;

            Log::warning('Itineraire: openrouteservice call failed.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
                'status' => $status,
            ]);

            match (true) {
                $status === 404 => $this->fail(422, 'Aucun itineraire trouve entre ces deux points.'),
                $status === 429 => $this->fail(429, 'Quota openrouteservice depasse, reessaie plus tard.'),
                default => $this->fail(502, 'Le service de calcul d\'itineraire ne repond pas.'),
            };
        }

        return $this->itineraireService->normalizeOrsRoute($response);
    }

    private function fail(int $status, string $message): never
    {
        throw new HttpResponseException(response()->json(['message' => $message], $status));
    }
}
