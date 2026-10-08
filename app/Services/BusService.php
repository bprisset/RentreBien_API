<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Collection;

class BusService
{
    private const SCHEDULE_WINDOW_MINUTES = 15;

    // ~5 km/h, meme vitesse que le profil foot-walking d'openrouteservice
    private const WALK_SPEED_METERS_PER_SECOND = 1.39;

    // Les rues ne vont pas en ligne droite : on majore la distance a vol d'oiseau
    private const WALK_DETOUR_FACTOR = 1.4;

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
            'shape_id' => ($row['shape_id'] ?? '') ?: null,
        ]);
    }

    public function timeToSeconds(string $time): int
    {
        [$hour, $minute, $second] = array_map('intval', array_pad(explode(':', $time), 3, '0'));

        return $hour * 3600 + $minute * 60 + $second;
    }

    public function estimateWalkSeconds(float $distanceMeters): int
    {
        return (int) ceil($distanceMeters * self::WALK_DETOUR_FACTOR / self::WALK_SPEED_METERS_PER_SECOND);
    }

    /**
     * Cherche le bus direct (sans correspondance) le plus rapide entre un arret proche du depart et un arret
     * proche de l'arrivee, sans tenir compte des horaires (marche + temps de trajet en bus + marche).
     *
     * @param  array<string, int>  $originStops  stop_id => temps de marche (s) depuis le point de depart
     * @param  array<string, int>  $destinationStops  stop_id => temps de marche (s) jusqu'au point d'arrivee
     */
    public function findBestDirectTrip(string $stopTimesFilePath, array $originStops, array $destinationStops): ?array
    {
        $handle = fopen($stopTimesFilePath, 'r');
        $columns = array_flip(fgetcsv($handle));

        $boardings = [];
        $alightings = [];

        while (($row = fgetcsv($handle)) !== false) {
            $stopId = $row[$columns['stop_id']] ?? null;
            $isOrigin = isset($originStops[$stopId]);
            $isDestination = isset($destinationStops[$stopId]);

            if (! $isOrigin && ! $isDestination) {
                continue;
            }

            $tripId = $row[$columns['trip_id']];
            $sequence = (int) $row[$columns['stop_sequence']];

            if ($isOrigin && ($row[$columns['pickup_type']] ?? '0') !== '1') {
                $boardings[$tripId][] = [
                    'stop_id' => $stopId,
                    'sequence' => $sequence,
                    'time' => $this->timeToSeconds($row[$columns['departure_time']]),
                ];
            }

            if ($isDestination && ($row[$columns['drop_off_type']] ?? '0') !== '1') {
                $alightings[$tripId][] = [
                    'stop_id' => $stopId,
                    'sequence' => $sequence,
                    'time' => $this->timeToSeconds($row[$columns['arrival_time']]),
                ];
            }
        }

        fclose($handle);

        $best = null;

        foreach ($boardings as $tripId => $tripBoardings) {
            foreach ($tripBoardings as $boarding) {
                foreach ($alightings[$tripId] ?? [] as $alighting) {
                    if ($alighting['sequence'] <= $boarding['sequence']) {
                        continue;
                    }

                    $rideSeconds = $alighting['time'] - $boarding['time'];
                    $totalSeconds = $originStops[$boarding['stop_id']] + $rideSeconds + $destinationStops[$alighting['stop_id']];

                    if ($best === null || $totalSeconds < $best['total_seconds']) {
                        $best = [
                            'trip_id' => $tripId,
                            'boarding_stop_id' => $boarding['stop_id'],
                            'alighting_stop_id' => $alighting['stop_id'],
                            'ride_seconds' => $rideSeconds,
                            'total_seconds' => $totalSeconds,
                        ];
                    }
                }
            }
        }

        return $best;
    }

    /**
     * @return array<int, array{lat: float, lon: float}>
     */
    public function loadShapePoints(string $shapesFilePath, string $shapeId): array
    {
        $handle = fopen($shapesFilePath, 'r');
        $columns = array_flip(fgetcsv($handle));

        $points = [];

        while (($line = fgets($handle)) !== false) {
            // Filtre rapide sur la ligne brute avant de parser le CSV (shapes.txt fait ~100 000 lignes)
            if (! str_contains($line, $shapeId)) {
                continue;
            }

            $row = str_getcsv($line);

            if (($row[$columns['shape_id']] ?? null) !== $shapeId) {
                continue;
            }

            $points[(int) $row[$columns['shape_pt_sequence']]] = [
                'lat' => (float) $row[$columns['shape_pt_lat']],
                'lon' => (float) $row[$columns['shape_pt_lon']],
            ];
        }

        fclose($handle);

        ksort($points);

        return array_values($points);
    }

    /**
     * Garde la portion du trace de la ligne comprise entre l'arret de montee et l'arret de descente.
     */
    public function cutShapeBetweenStops(array $shapePoints, array $fromStop, array $toStop): array
    {
        $fromIndex = $this->closestPointIndex($shapePoints, $fromStop, 0);
        $toIndex = $this->closestPointIndex($shapePoints, $toStop, $fromIndex);

        return [
            ['lat' => $fromStop['lat'], 'lon' => $fromStop['lon']],
            ...array_slice($shapePoints, $fromIndex, $toIndex - $fromIndex + 1),
            ['lat' => $toStop['lat'], 'lon' => $toStop['lon']],
        ];
    }

    public function traceLengthInMeters(array $trace): float
    {
        $length = 0.0;

        for ($i = 1, $count = count($trace); $i < $count; $i++) {
            $length += $this->geoService->distanceInMeters($trace[$i - 1]['lat'], $trace[$i - 1]['lon'], $trace[$i]['lat'], $trace[$i]['lon']);
        }

        return $length;
    }

    private function closestPointIndex(array $points, array $target, int $startIndex): int
    {
        $bestIndex = $startIndex;
        $bestDistance = INF;

        for ($i = $startIndex, $count = count($points); $i < $count; $i++) {
            $distance = $this->geoService->distanceInMeters($target['lat'], $target['lon'], $points[$i]['lat'], $points[$i]['lon']);

            if ($distance < $bestDistance) {
                $bestDistance = $distance;
                $bestIndex = $i;
            }
        }

        return $bestIndex;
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
