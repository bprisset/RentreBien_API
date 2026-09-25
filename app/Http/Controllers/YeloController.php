<?php

namespace App\Http\Controllers;

use App\Http\Requests\CoordinatesRequest;
use App\Providers\YeloProvider;
use Illuminate\Http\JsonResponse;

class YeloController extends Controller
{
    public function __construct(
        private readonly YeloProvider $yeloProvider,
    ) {
    }

    public function stations(): JsonResponse
    {
        return response()->json($this->yeloProvider->getStations());
    }

    public function nearbyStations(CoordinatesRequest $request): JsonResponse
    {
        $coordinates = $request->validated();

        return response()->json(
            $this->yeloProvider->getNearbyStations((float) $coordinates['lat'], (float) $coordinates['lon'])
        );
    }
}
