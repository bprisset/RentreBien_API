<?php

namespace App\Providers;

use App\Services\BusService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class BusProvider
{
    private const GTFS_DIRECTORY = 'gtfs';

    private const CACHE_TTL_HOURS = 24;

    private const REQUIRED_FILES = ['routes.txt', 'trips.txt', 'stops.txt', 'stop_times.txt', 'shapes.txt'];

    private const NEARBY_RADIUS_METERS = 500;

    private const GTFS_DOWNLOAD_TIMEOUT_SECONDS = 180;

    public function __construct(
        private readonly BusService $busService,
    ) {
    }

    public function getBusesAtTime(string $time): array
    {
        $this->ensureGtfsFilesAreFresh();

        $startTime = $this->busService->normalizeTime($time);
        $endTime = $this->busService->addScheduleWindow($startTime);

        $routes = $this->busService->loadRoutesIndex($this->gtfsFilePath('routes.txt'));
        $trips = $this->busService->loadTripsIndex($this->gtfsFilePath('trips.txt'));
        $stops = $this->busService->loadStopsIndex($this->gtfsFilePath('stops.txt'));

        return [
            'horaire' => $startTime,
            'horaire_max' => $endTime,
            'bus' => $this->busService->findBusesInRange(
                $this->gtfsFilePath('stop_times.txt'),
                $startTime,
                $endTime,
                $trips,
                $routes,
                $stops,
            ),
        ];
    }

    public function getNearbyStops(float $lat, float $lon, ?string $time = null): array
    {
        $this->ensureGtfsFilesAreFresh();

        $stopsIndex = $this->busService->loadStopsIndex($this->gtfsFilePath('stops.txt'));
        $nearbyStops = $this->busService->filterStopsWithinRadius($stopsIndex, $lat, $lon, self::NEARBY_RADIUS_METERS);

        $result = ['arrets' => $nearbyStops];

        if ($time === null) {
            return $result;
        }

        $startTime = $this->busService->normalizeTime($time);
        $endTime = $this->busService->addScheduleWindow($startTime);

        $routes = $this->busService->loadRoutesIndex($this->gtfsFilePath('routes.txt'));
        $trips = $this->busService->loadTripsIndex($this->gtfsFilePath('trips.txt'));
        $allowedStopIds = array_flip($nearbyStops->pluck('id')->all());

        $result['horaire'] = $startTime;
        $result['horaire_max'] = $endTime;
        $result['bus'] = $this->busService->findBusesInRange(
            $this->gtfsFilePath('stop_times.txt'),
            $startTime,
            $endTime,
            $trips,
            $routes,
            $stopsIndex,
            $allowedStopIds,
        );

        return $result;
    }

    /**
     * Bus direct le plus rapide entre deux points (sans tenir compte des horaires), ou null si aucun.
     */
    public function findDirectBus(float $departLat, float $departLon, float $arriveeLat, float $arriveeLon): ?array
    {
        $this->ensureGtfsFilesAreFresh();

        $stopsIndex = $this->busService->loadStopsIndex($this->gtfsFilePath('stops.txt'));
        $originStops = $this->walkSecondsToNearbyStops($stopsIndex, $departLat, $departLon);
        $destinationStops = $this->walkSecondsToNearbyStops($stopsIndex, $arriveeLat, $arriveeLon);

        if ($originStops === [] || $destinationStops === []) {
            return null;
        }

        $best = $this->busService->findBestDirectTrip($this->gtfsFilePath('stop_times.txt'), $originStops, $destinationStops);

        if ($best === null) {
            return null;
        }

        $trip = $this->busService->loadTripsIndex($this->gtfsFilePath('trips.txt'))[$best['trip_id']];
        $route = $this->busService->loadRoutesIndex($this->gtfsFilePath('routes.txt'))[$trip['route_id']] ?? null;
        $fromStop = $stopsIndex[$best['boarding_stop_id']];
        $toStop = $stopsIndex[$best['alighting_stop_id']];

        $shapePoints = $trip['shape_id'] !== null
            ? $this->busService->loadShapePoints($this->gtfsFilePath('shapes.txt'), $trip['shape_id'])
            : [];

        $trace = $shapePoints !== []
            ? $this->busService->cutShapeBetweenStops($shapePoints, $fromStop, $toStop)
            : [['lat' => $fromStop['lat'], 'lon' => $fromStop['lon']], ['lat' => $toStop['lat'], 'lon' => $toStop['lon']]];

        return [
            'ligne' => $route['short_name'] ?? $route['long_name'] ?? null,
            'destination' => $trip['headsign'],
            'arret_depart' => ['name' => $fromStop['name'], 'lat' => $fromStop['lat'], 'lon' => $fromStop['lon']],
            'arret_arrivee' => ['name' => $toStop['name'], 'lat' => $toStop['lat'], 'lon' => $toStop['lon']],
            'distance_metres' => round($this->busService->traceLengthInMeters($trace)),
            'duree_secondes' => $best['ride_seconds'],
            'trace' => $trace,
        ];
    }

    /**
     * @return array<string, int> stop_id => temps de marche estime (s)
     */
    private function walkSecondsToNearbyStops(array $stopsIndex, float $lat, float $lon): array
    {
        return $this->busService->filterStopsWithinRadius($stopsIndex, $lat, $lon, self::NEARBY_RADIUS_METERS)
            ->mapWithKeys(fn (array $stop) => [$stop['id'] => $this->busService->estimateWalkSeconds($stop['distance_metres'])])
            ->all();
    }

    private function ensureGtfsFilesAreFresh(): void
    {
        $disk = Storage::disk('local');

        $isFresh = collect(self::REQUIRED_FILES)->every(
            fn (string $file) => $disk->exists(self::GTFS_DIRECTORY.'/'.$file)
                && $disk->lastModified(self::GTFS_DIRECTORY.'/'.$file) > now()->subHours(self::CACHE_TTL_HOURS)->timestamp
        );

        if ($isFresh) {
            return;
        }

        $disk->makeDirectory(self::GTFS_DIRECTORY);

        $zipPath = $disk->path(self::GTFS_DIRECTORY.'/gtfs.zip');
        file_put_contents($zipPath, Http::timeout(self::GTFS_DOWNLOAD_TIMEOUT_SECONDS)->get(config('services.bus.gtfs_zip_url'))->throw()->body());

        $zip = new ZipArchive();
        $zip->open($zipPath);
        $zip->extractTo($disk->path(self::GTFS_DIRECTORY));
        $zip->close();

        unlink($zipPath);

        // L'extraction conserve la date des fichiers dans le zip : on la remet a maintenant
        // pour que le controle de fraicheur ne relance pas le telechargement a chaque requete
        foreach (self::REQUIRED_FILES as $file) {
            touch($this->gtfsFilePath($file));
        }
    }

    private function gtfsFilePath(string $file): string
    {
        return Storage::disk('local')->path(self::GTFS_DIRECTORY.'/'.$file);
    }
}
