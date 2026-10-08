<?php

namespace App\Http\Controllers;

use App\Http\Requests\ItineraireRequest;
use App\Providers\ItineraireProvider;
use Illuminate\Http\JsonResponse;

class ItineraireController extends Controller
{
    public function __construct(
        private readonly ItineraireProvider $itineraireProvider,
    ) {
    }

    public function calculer(ItineraireRequest $request): JsonResponse
    {
        $data = $request->validated();

        return response()->json(
            $this->itineraireProvider->getItineraire(
                ['lat' => (float) $data['depart']['lat'], 'lon' => (float) $data['depart']['lon']],
                ['lat' => (float) $data['arrivee']['lat'], 'lon' => (float) $data['arrivee']['lon']],
                $data['profil'] ?? ItineraireProvider::DEFAULT_PROFIL,
            )
        );
    }
}
