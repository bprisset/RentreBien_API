<?php

namespace App\Services;

use Illuminate\Support\Collection;

class YeloService
{
    public function __construct(
        private readonly GeoService $geoService,
    ) {
    }

    public function normalizeStations(array $stations): Collection
    {
        return collect($stations)
            ->map(fn (array $station) => $this->normalizeStation($station))
            ->values();
    }

    public function filterWithinRadius(Collection $stations, float $lat, float $lon, float $radiusMeters): Collection
    {
        return $stations
            ->map(function (array $station) use ($lat, $lon) {
                $station['distance_metres'] = $station['lat'] !== null && $station['lon'] !== null
                    ? round($this->geoService->distanceInMeters($lat, $lon, $station['lat'], $station['lon']))
                    : null;

                return $station;
            })
            ->filter(fn (array $station) => $station['distance_metres'] !== null && $station['distance_metres'] <= $radiusMeters)
            ->sortBy('distance_metres')
            ->values();
    }

    private function normalizeStation(array $station): array
    {
        return [
            'id' => $station['station_id'] ?? null,
            'name' => $this->extractName($station),
            'lat' => $station['lat'] ?? null,
            'lon' => $station['lon'] ?? null,
            'places_disponibles' => $station['num_docks_available'] ?? null,
            'velos_disponibles' => $station['num_vehicles_available'] ?? null,
        ];
    }

    private function extractName(array $station): ?string
    {
        return collect($station['name'] ?? [])->firstWhere('language', 'fr')['text']
            ?? $station['name'][0]['text']
            ?? $station['station_id']
            ?? null;
    }
}
