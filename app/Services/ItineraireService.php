<?php

namespace App\Services;

class ItineraireService
{
    /**
     * @return array{distance_metres: float, duree_secondes: float, trace: array<int, array{lat: float, lon: float}>}
     */
    public function normalizeOrsRoute(array $response): array
    {
        $feature = $response['features'][0] ?? [];
        $summary = $feature['properties']['summary'] ?? [];

        return [
            'distance_metres' => round($summary['distance'] ?? 0),
            'duree_secondes' => round($summary['duration'] ?? 0),
            // openrouteservice renvoie des points [lon, lat]
            'trace' => array_map(
                fn (array $point) => ['lat' => $point[1], 'lon' => $point[0]],
                $feature['geometry']['coordinates'] ?? [],
            ),
        ];
    }

    public function buildBusItineraire(array $walkToStop, array $bus, array $walkFromStop): array
    {
        return [
            'profil' => 'bus',
            'distance_metres' => $walkToStop['distance_metres'] + $bus['distance_metres'] + $walkFromStop['distance_metres'],
            'duree_secondes' => $walkToStop['duree_secondes'] + $bus['duree_secondes'] + $walkFromStop['duree_secondes'],
            'bus' => [
                'ligne' => $bus['ligne'],
                'destination' => $bus['destination'],
                'arret_depart' => $bus['arret_depart']['name'],
                'arret_arrivee' => $bus['arret_arrivee']['name'],
            ],
            'trace' => [...$walkToStop['trace'], ...$bus['trace'], ...$walkFromStop['trace']],
        ];
    }

    public function buildCyclingItineraire(
        array $walkToDepartureStation,
        array $departureStation,
        array $cyclingBetweenStations,
        array $arrivalStation,
        array $walkFromArrivalStation,
    ): array {
        return [
            'profil' => 'cycling',
            'distance_metres' => $walkToDepartureStation['distance_metres']
                + $cyclingBetweenStations['distance_metres']
                + $walkFromArrivalStation['distance_metres'],
            'duree_secondes' => $walkToDepartureStation['duree_secondes']
                + $cyclingBetweenStations['duree_secondes']
                + $walkFromArrivalStation['duree_secondes'],
            'station_depart' => [
                'id' => $departureStation['id'],
                'name' => $departureStation['name'],
                'lat' => $departureStation['lat'],
                'lon' => $departureStation['lon'],
                'velos_disponibles' => $departureStation['velos_disponibles'],
                'distance_depart_metres' => $departureStation['distance_metres'],
            ],
            'station_arrivee' => [
                'id' => $arrivalStation['id'],
                'name' => $arrivalStation['name'],
                'lat' => $arrivalStation['lat'],
                'lon' => $arrivalStation['lon'],
                'places_disponibles' => $arrivalStation['places_disponibles'],
                'distance_arrivee_metres' => $arrivalStation['distance_metres'],
            ],
            'trace' => [
                ...$walkToDepartureStation['trace'],
                ...$cyclingBetweenStations['trace'],
                ...$walkFromArrivalStation['trace'],
            ],
        ];
    }
}
