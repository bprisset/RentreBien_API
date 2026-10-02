<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Collection;

class BusService
{
    private const SCHEDULE_WINDOW_MINUTES = 15;

    public function __construct(
        private readonly GeoService $geoService,
    ) {
    }

    public function normalizeTime(string $time): string
    {
        [$hour, $minute, $second] = array_pad(explode(':', $time), 3, '00');

        return sprintf('%02d:%02d:%02d', $hour, $minute, $second);
    }

    public function addScheduleWindow(string $normalizedTime): string
    {
        [$hour, $minute, $second] = array_map('intval', explode(':', $normalizedTime));

        $totalSeconds = $hour * 3600 + $minute * 60 + $second + self::SCHEDULE_WINDOW_MINUTES * 60;

        return sprintf('%02d:%02d:%02d', intdiv($totalSeconds, 3600), intdiv($totalSeconds % 3600, 60), $totalSeconds % 60);
    }

    public function loadRoutesIndex(string $routesFilePath): array
    {
        return $this->indexCsvFile($routesFilePath, 'route_id', fn (array $row) => [
            'short_name' => $row['route_short_name'] ?: null,
            'long_name' => $row['route_long_name'] ?: null,
        ]);
    }

    public function loadTripsIndex(string $tripsFilePath): array
    {
        return $this->indexCsvFile($tripsFilePath, 'trip_id', fn (array $row) => [
            'route_id' => $row['route_id'] ?? null,
            'headsign' => $row['trip_headsign'] ?: null,
        ]);
    }

    public function loadStopsIndex(string $stopsFilePath): array
    {
        return $this->indexCsvFile(
            $stopsFilePath,
            'stop_id',
            fn (array $row) => [
                'name' => $row['stop_name'] ?: null,
                'lat' => $row['stop_lat'] !== '' ? (float) $row['stop_lat'] : null,
                'lon' => $row['stop_lon'] !== '' ? (float) $row['stop_lon'] : null,
            ],
            fn (array $row) => in_array($row['location_type'] ?? '', ['', '0'], true),
        );
    }

    public function findBusesInRange(
        string $stopTimesFilePath,
        string $startTime,
        string $endTime,
        array $trips,
        array $routes,
        array $stops,
        ?array $allowedStopIds = null,
    ): array {
        $handle = fopen($stopTimesFilePath, 'r');
        $header = fgetcsv($handle);
        $columns = array_flip($header);

        $buses = [];

        while (($row = fgetcsv($handle)) !== false) {
            $departureTime = $row[$columns['departure_time']] ?? null;

            if ($departureTime === null || $departureTime < $startTime || $departureTime > $endTime) {
                continue;
            }

            $stopId = $row[$columns['stop_id']] ?? null;

            if ($allowedStopIds !== null && ! isset($allowedStopIds[$stopId])) {
                continue;
            }

            $trip = $trips[$row[$columns['trip_id']] ?? null] ?? null;
            $route = $trip ? ($routes[$trip['route_id']] ?? null) : null;
            $stop = $stops[$stopId] ?? null;

            $buses[] = [
                'ligne' => $route['short_name'] ?? $route['long_name'] ?? null,
                'destination' => $trip['headsign'] ?? null,
                'arret' => $stop['name'] ?? null,
                'heure_depart' => $departureTime,
            ];
        }

        fclose($handle);

        usort($buses, fn (array $a, array $b) => $a['heure_depart'] <=> $b['heure_depart']);

        return $buses;
    }

    public function filterStopsWithinRadius(array $stopsIndex, float $lat, float $lon, float $radiusMeters): Collection
    {
        return collect($stopsIndex)
            ->map(function (array $stop, string $stopId) use ($lat, $lon) {
                $stop['id'] = $stopId;
                $stop['distance_metres'] = $stop['lat'] !== null && $stop['lon'] !== null
                    ? round($this->geoService->distanceInMeters($lat, $lon, $stop['lat'], $stop['lon']))
                    : null;

                return $stop;
            })
            ->filter(fn (array $stop) => $stop['distance_metres'] !== null && $stop['distance_metres'] <= $radiusMeters)
            ->sortBy('distance_metres')
            ->values();
    }

    private function indexCsvFile(string $filePath, string $keyColumn, Closure $mapper, ?Closure $filter = null): array
    {
        $handle = fopen($filePath, 'r');
        $header = fgetcsv($handle);

        $index = [];

        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) !== count($header)) {
                continue;
            }

            $row = array_combine($header, $row);

            if ($filter && ! $filter($row)) {
                continue;
            }

            $index[$row[$keyColumn]] = $mapper($row);
        }

        fclose($handle);

        return $index;
    }
}
