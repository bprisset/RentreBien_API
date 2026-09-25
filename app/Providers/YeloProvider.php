<?php

namespace App\Providers;

use App\Services\YeloService;
use Illuminate\Support\Facades\Http;

class YeloProvider
{
    private const GBFS_URL = 'https://opendata.agglo-larochelle.fr/sites/default/files/dataset/2dc/df9ac-ca89-4e3f-af7e-5d75f255ee5e/gbfs.json';

    private const NEARBY_RADIUS_METERS = 500;

    public function __construct(
        private readonly YeloService $yeloService,
    ) {
    }

    public function getStations(): array
    {
        $feed = $this->fetchFeed();

        return [
            'updated_at' => $feed['last_updated'] ?? null,
            'stations' => $this->yeloService->normalizeStations($feed['data']['stations'] ?? []),
        ];
    }

    public function getNearbyStations(float $lat, float $lon): array
    {
        $feed = $this->fetchFeed();
        $stations = $this->yeloService->normalizeStations($feed['data']['stations'] ?? []);

        return [
            'updated_at' => $feed['last_updated'] ?? null,
            'stations' => $this->yeloService->filterWithinRadius($stations, $lat, $lon, self::NEARBY_RADIUS_METERS),
        ];
    }

    private function fetchFeed(): array
    {
        return Http::get(self::GBFS_URL)->throw()->json();
    }
}
