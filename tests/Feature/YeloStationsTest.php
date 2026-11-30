<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class YeloStationsTest extends TestCase
{
    private const REALTIME_URL = 'https://yelo.test/bikes-real-time.json';

    private const GBFS_URL = 'https://gbfs.test/gbfs.json';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.yelo.agglo_api_key' => 'test-yelo-key',
            'services.yelo.agglo_api_url' => 'https://yelo.test',
            'services.yelo.gbfs_url' => self::GBFS_URL,
        ]);

        Cache::flush();
        Http::preventStrayRequests();
    }

    public function test_realtime_rate_limit_is_retried_once(): void
    {
        Http::fake([
            self::REALTIME_URL => Http::sequence()
                ->push(['message' => 'Rate limit exceeded'], 429)
                ->push($this->realtimeFeed('Station apres nouvel essai')),
        ]);

        $this->getJson('/api/yelo/stations')
            ->assertOk()
            ->assertJsonPath('stations.0.name', 'Station apres nouvel essai');

        Http::assertSentCount(2);
    }

    public function test_last_known_data_is_served_when_realtime_api_fails(): void
    {
        Http::fake([
            self::REALTIME_URL => Http::sequence()
                ->push($this->realtimeFeed('Station connue'))
                ->push(['message' => 'Internal error'], 500),
        ]);

        $this->getJson('/api/yelo/stations')->assertOk();

        // Le cache court (30 s) expire : l'appel suivant echoue et la derniere donnee connue est servie
        $this->travel(31)->seconds();

        $this->getJson('/api/yelo/stations')
            ->assertOk()
            ->assertJsonPath('stations.0.name', 'Station connue');
    }

    public function test_returns_503_when_no_bike_source_is_available(): void
    {
        Http::fake([
            self::REALTIME_URL => Http::response(['message' => 'Internal error'], 500),
            self::GBFS_URL => Http::response('<html>Not found</html>', 404),
        ]);

        $this->getJson('/api/yelo/stations')
            ->assertStatus(503)
            ->assertJsonPath('message', 'Les disponibilites des velos Yelo sont momentanement indisponibles.');
    }

    private function realtimeFeed(string $stationName): array
    {
        return [
            'network' => [
                'stations' => [
                    [
                        'id' => 'station-1',
                        'name' => $stationName,
                        'latitude' => 46.156,
                        'longitude' => -1.152,
                        'empty_slots' => 4,
                        'free_bikes' => 6,
                        'timestamp' => '2026-11-30T20:41:28.000Z',
                    ],
                ],
            ],
        ];
    }
}
