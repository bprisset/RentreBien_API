<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;

class YeloService
{
    private const DISPLAY_TIMEZONE = 'Europe/Paris';

    public function __construct(
        private readonly GeoService $geoService,
    ) {}

    public function normalizeTimestamp(?string $timestamp): ?string
    {
        return $timestamp !== null
            ? Carbon::parse($timestamp)->setTimezone(self::DISPLAY_TIMEZONE)->toIso8601String()
            : null;
    }

    public function normalizeRealtimeStations(array $stations): Collection
    {
        return collect($stations)
            ->map(fn (array $station) => $this->normalizeRealtimeStation($station))
            ->values();
    }

    public function normalizeGbfsStations(array $stations): Collection
    {
        return collect($stations)
            ->map(fn (array $station) => $this->normalizeGbfsStation($station))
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

    public function findClosestStationWithAvailableBike(Collection $stations, float $lat, float $lon): ?array
    {
        return $this->findClosestStation($stations, $lat, $lon, 'velos_disponibles');
    }

    public function findClosestStationWithAvailableDock(Collection $stations, float $lat, float $lon): ?array
    {
        return $this->findClosestStation($stations, $lat, $lon, 'places_disponibles');
    }

    private function findClosestStation(
        Collection $stations,
        float $lat,
        float $lon,
        string $availabilityField,
    ): ?array {
        return $stations
            ->filter(fn (array $station) => ($station[$availabilityField] ?? 0) > 0
                && is_numeric($station['lat'] ?? null)
                && is_numeric($station['lon'] ?? null))
            ->map(function (array $station) use ($lat, $lon) {
                $station['distance_metres'] = round($this->geoService->distanceInMeters(
                    $lat,
                    $lon,
                    (float) $station['lat'],
                    (float) $station['lon'],
                ));

                return $station;
            })
            ->sortBy('distance_metres')
            ->first();
    }

    private function normalizeRealtimeStation(array $station): array
    {
        return [
            'id' => $station['id'] ?? null,
            'name' => $station['name'] ?? null,
            'lat' => $station['latitude'] ?? null,
            'lon' => $station['longitude'] ?? null,
            'places_disponibles' => $station['empty_slots'] ?? null,
            'velos_disponibles' => $station['free_bikes'] ?? null,
        ];
    }

    private function normalizeGbfsStation(array $station): array
    {
        return [
            'id' => $station['station_id'] ?? null,
            'name' => $this->extractGbfsName($station),
            'lat' => $station['lat'] ?? null,
            'lon' => $station['lon'] ?? null,
            'places_disponibles' => $station['num_docks_available'] ?? null,
            'velos_disponibles' => $station['num_vehicles_available'] ?? null,
        ];
    }

    private function extractGbfsName(array $station): ?string
    {
        return collect($station['name'] ?? [])->firstWhere('language', 'fr')['text']
            ?? $station['name'][0]['text']
            ?? $station['station_id']
            ?? null;
    }
}
