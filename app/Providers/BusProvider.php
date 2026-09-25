<?php

namespace App\Providers;

use App\Services\BusService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class BusProvider
{
    private const GTFS_ZIP_URL = 'https://www.data.gouv.fr/api/1/datasets/r/030b9c31-4237-4355-a4d5-842861d225be';

    private const GTFS_DIRECTORY = 'gtfs';

    private const CACHE_TTL_HOURS = 24;

    private const REQUIRED_FILES = ['routes.txt', 'trips.txt', 'stops.txt', 'stop_times.txt'];

    private const NEARBY_RADIUS_METERS = 500;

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
        file_put_contents($zipPath, Http::get(self::GTFS_ZIP_URL)->throw()->body());

        $zip = new ZipArchive();
        $zip->open($zipPath);
        $zip->extractTo($disk->path(self::GTFS_DIRECTORY));
        $zip->close();

        unlink($zipPath);
    }

    private function gtfsFilePath(string $file): string
    {
        return Storage::disk('local')->path(self::GTFS_DIRECTORY.'/'.$file);
    }
}
