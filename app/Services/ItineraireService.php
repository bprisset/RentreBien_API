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

    public function buildCyclingItineraire(array $cyclingToStation, array $station, array $walkFromStation): array
    {
        return [
            'profil' => 'cycling',
            'distance_metres' => $cyclingToStation['distance_metres'] + $walkFromStation['distance_metres'],
            'duree_secondes' => $cyclingToStation['duree_secondes'] + $walkFromStation['duree_secondes'],
            'station_arrivee' => [
                'id' => $station['id'],
                'name' => $station['name'],
                'lat' => $station['lat'],
                'lon' => $station['lon'],
                'places_disponibles' => $station['places_disponibles'],
                'distance_arrivee_metres' => $station['distance_metres'],
            ],
            'trace' => [...$cyclingToStation['trace'], ...$walkFromStation['trace']],
        ];
    }
}
