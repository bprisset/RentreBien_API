<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ItineraireTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.ors.api_key' => 'test-ors-key',
            'services.ors.api_url' => 'https://ors.test',
            'services.yelo.agglo_api_key' => 'test-yelo-key',
            'services.yelo.agglo_api_url' => 'https://yelo.test',
        ]);

        Cache::flush();
        Http::preventStrayRequests();
    }

    public function test_cycling_profile_uses_available_departure_and_arrival_stations(): void
    {
        Http::fake(function (Request $request) {
            if ($request->url() === 'https://yelo.test/bikes-real-time.json') {
                return Http::response([
                    'network' => [
                        'stations' => [
                            [
                                'id' => 'no-bike-nearest',
                                'name' => 'Station sans velo',
                                'latitude' => 46.1501,
                                'longitude' => -1.1501,
                                'empty_slots' => 8,
                                'free_bikes' => 0,
                            ],
                            [
                                'id' => 'departure-available',
                                'name' => 'Station de depart',
                                'latitude' => 46.151,
                                'longitude' => -1.151,
                                'empty_slots' => 2,
                                'free_bikes' => 3,
                            ],
                            [
                                'id' => 'full-arrival-nearest',
                                'name' => 'Station pleine a l\'arrivee',
                                'latitude' => 46.1601,
                                'longitude' => -1.1601,
                                'empty_slots' => 0,
                                'free_bikes' => 8,
                            ],
                            [
                                'id' => 'arrival-available',
                                'name' => 'Station de retour',
                                'latitude' => 46.161,
                                'longitude' => -1.161,
                                'empty_slots' => 2,
                                'free_bikes' => 4,
                            ],
                            [
                                'id' => 'available-far',
                                'name' => 'Station disponible eloignee',
                                'latitude' => 46.17,
                                'longitude' => -1.17,
                                'empty_slots' => 5,
                                'free_bikes' => 2,
                            ],
                        ],
                    ],
                ]);
            }

            if ($request->url() === 'https://ors.test/v2/directions/cycling-regular/geojson') {
                return Http::response($this->orsRoute(
                    1000,
                    300,
                    [[-1.151, 46.151], [-1.161, 46.161]],
                ));
            }

            if ($request->url() === 'https://ors.test/v2/directions/foot-walking/geojson') {
                if ($request->data()['coordinates'] === [[-1.15, 46.15], [-1.151, 46.151]]) {
                    return Http::response($this->orsRoute(
                        100,
                        80,
                        [[-1.15, 46.15], [-1.151, 46.151]],
                    ));
                }

                return Http::response($this->orsRoute(
                    150,
                    120,
                    [[-1.161, 46.161], [-1.16, 46.16]],
                ));
            }

            return Http::response([], 500);
        });

        $response = $this->getJson('/api/itineraire?'.http_build_query([
            'depart' => ['lat' => 46.15, 'lon' => -1.15],
            'arrivee' => ['lat' => 46.16, 'lon' => -1.16],
            'profil' => 'cycling',
        ]));

        $response
            ->assertOk()
            ->assertJson([
                'profil' => 'cycling',
                'distance_metres' => 1250,
                'duree_secondes' => 500,
                'station_depart' => [
                    'id' => 'departure-available',
                    'name' => 'Station de depart',
                    'lat' => 46.151,
                    'lon' => -1.151,
                    'velos_disponibles' => 3,
                ],
                'station_arrivee' => [
                    'id' => 'arrival-available',
                    'name' => 'Station de retour',
                    'lat' => 46.161,
                    'lon' => -1.161,
                    'places_disponibles' => 2,
                ],
                'trace' => [
                    ['lat' => 46.15, 'lon' => -1.15],
                    ['lat' => 46.151, 'lon' => -1.151],
                    ['lat' => 46.151, 'lon' => -1.151],
                    ['lat' => 46.161, 'lon' => -1.161],
                    ['lat' => 46.161, 'lon' => -1.161],
                    ['lat' => 46.16, 'lon' => -1.16],
                ],
            ]);

        Http::assertSentCount(4);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://ors.test/v2/directions/cycling-regular/geojson'
            && $request->data()['coordinates'] === [[-1.151, 46.151], [-1.161, 46.161]]);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://ors.test/v2/directions/foot-walking/geojson'
            && $request->data()['coordinates'] === [[-1.15, 46.15], [-1.151, 46.151]]);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://ors.test/v2/directions/foot-walking/geojson'
            && $request->data()['coordinates'] === [[-1.161, 46.161], [-1.16, 46.16]]);
    }

    public function test_cycling_profile_returns_422_when_no_station_has_an_available_dock(): void
    {
        Http::fake([
            'https://yelo.test/bikes-real-time.json' => Http::response([
                'network' => [
                    'stations' => [
                        [
                            'id' => 'full',
                            'name' => 'Station pleine',
                            'latitude' => 46.16,
                            'longitude' => -1.16,
                            'empty_slots' => 0,
                            'free_bikes' => 8,
                        ],
                    ],
                ],
            ]),
        ]);

        $response = $this->getJson('/api/itineraire?'.http_build_query([
            'depart' => ['lat' => 46.15, 'lon' => -1.15],
            'arrivee' => ['lat' => 46.16, 'lon' => -1.16],
            'profil' => 'cycling',
        ]));

        $response
            ->assertStatus(422)
            ->assertExactJson([
                'message' => 'Aucune station Yelo ne dispose d\'une place libre.',
            ]);

        Http::assertSentCount(1);
    }

    public function test_cycling_profile_returns_422_when_no_station_has_an_available_bike(): void
    {
        Http::fake([
            'https://yelo.test/bikes-real-time.json' => Http::response([
                'network' => [
                    'stations' => [
                        [
                            'id' => 'empty',
                            'name' => 'Station sans velo',
                            'latitude' => 46.15,
                            'longitude' => -1.15,
                            'empty_slots' => 8,
                            'free_bikes' => 0,
                        ],
                    ],
                ],
            ]),
        ]);

        $response = $this->getJson('/api/itineraire?'.http_build_query([
            'depart' => ['lat' => 46.15, 'lon' => -1.15],
            'arrivee' => ['lat' => 46.16, 'lon' => -1.16],
            'profil' => 'cycling',
        ]));

        $response
            ->assertStatus(422)
            ->assertExactJson([
                'message' => 'Aucune station Yelo ne dispose d\'un velo disponible.',
            ]);

        Http::assertSentCount(1);
    }

    private function orsRoute(float $distance, float $duration, array $coordinates): array
    {
        return [
            'features' => [[
                'properties' => [
                    'summary' => [
                        'distance' => $distance,
                        'duration' => $duration,
                    ],
                ],
                'geometry' => [
                    'coordinates' => $coordinates,
                ],
            ]],
        ];
    }
}
