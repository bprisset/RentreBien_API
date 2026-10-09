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

    public const PROFIL_CYCLING = 'cycling';

    public const DEFAULT_PROFIL = 'foot-walking';

    private const ORS_PROFIL_CYCLING = 'cycling-regular';

    private const ORS_PROFIL_WALKING = 'foot-walking';

    private const TIMEOUT_SECONDS = 10;

    public function __construct(
        private readonly ItineraireService $itineraireService,
        private readonly BusProvider $busProvider,
        private readonly YeloProvider $yeloProvider,
    ) {}

    public static function profils(): array
    {
        return [self::DEFAULT_PROFIL, self::PROFIL_CYCLING, self::PROFIL_BUS];
    }

    public function getItineraire(array $depart, array $arrivee, string $profil): array
    {
        if ($profil === self::PROFIL_BUS) {
            return $this->getBusItineraire($depart, $arrivee);
        }

        if ($profil === self::PROFIL_CYCLING) {
            return $this->getCyclingItineraire($depart, $arrivee);
        }

        return [
            'profil' => $profil,
            ...$this->fetchRoute(self::ORS_PROFIL_WALKING, $depart, $arrivee),
        ];
    }

    private function getCyclingItineraire(array $depart, array $arrivee): array
    {
        $stations = $this->yeloProvider->findTripStations(
            $depart['lat'],
            $depart['lon'],
            $arrivee['lat'],
            $arrivee['lon'],
        );

        if ($stations['depart'] === null) {
            $this->fail(422, 'Aucune station Yelo ne dispose d\'un velo disponible.');
        }

        if ($stations['arrivee'] === null) {
            $this->fail(422, 'Aucune station Yelo ne dispose d\'une place libre.');
        }

        $departureStationCoordinates = [
            'lat' => (float) $stations['depart']['lat'],
            'lon' => (float) $stations['depart']['lon'],
        ];
        $arrivalStationCoordinates = [
            'lat' => (float) $stations['arrivee']['lat'],
            'lon' => (float) $stations['arrivee']['lon'],
        ];

        return $this->itineraireService->buildCyclingItineraire(
            $this->fetchRoute(self::ORS_PROFIL_WALKING, $depart, $departureStationCoordinates),
            $stations['depart'],
            $this->fetchRoute(
                self::ORS_PROFIL_CYCLING,
                $departureStationCoordinates,
                $arrivalStationCoordinates,
            ),
            $stations['arrivee'],
            $this->fetchRoute(self::ORS_PROFIL_WALKING, $arrivalStationCoordinates, $arrivee),
        );
    }

    private function getBusItineraire(array $depart, array $arrivee): array
    {
        $bus = $this->busProvider->findDirectBus($depart['lat'], $depart['lon'], $arrivee['lat'], $arrivee['lon']);

        if ($bus === null) {
            $this->fail(422, 'Aucun bus direct trouve entre ces deux points.');
        }

        return $this->itineraireService->buildBusItineraire(
            $this->fetchRoute(self::ORS_PROFIL_WALKING, $depart, $bus['arret_depart']),
            $bus,
            $this->fetchRoute(self::ORS_PROFIL_WALKING, $bus['arret_arrivee'], $arrivee),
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
