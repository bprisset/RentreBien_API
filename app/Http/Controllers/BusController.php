<?php

namespace App\Http\Controllers;

use App\Http\Requests\BusNearbyStopsRequest;
use App\Http\Requests\BusScheduleRequest;
use App\Providers\BusProvider;
use Illuminate\Http\JsonResponse;

class BusController extends Controller
{
    public function __construct(
        private readonly BusProvider $busProvider,
    ) {
    }

    public function stops(BusScheduleRequest $request): JsonResponse
    {
        return response()->json($this->busProvider->getBusesAtTime($request->validated('horaire')));
    }

    public function nearbyStops(BusNearbyStopsRequest $request): JsonResponse
    {
        $data = $request->validated();

        return response()->json(
            $this->busProvider->getNearbyStops((float) $data['lat'], (float) $data['lon'], $data['horaire'] ?? null)
        );
    }
}
