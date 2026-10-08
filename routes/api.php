<?php

use App\Http\Controllers\BusController;
use App\Http\Controllers\ItineraireController;
use App\Http\Controllers\YeloController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response(
        <<<'HTML'
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>RentreBien_API</title>
    <style>
        html,
        body {
            height: 100%;
            margin: 0;
        }

        body {
            align-items: center;
            background: #ffffff;
            color: #111827;
            display: flex;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            justify-content: center;
        }

        h1 {
            font-size: clamp(3rem, 10vw, 7rem);
            margin: 0;
            text-align: center;
        }
    </style>
</head>
<body>
    <h1>RentreBien_API</h1>
</body>
</html>
HTML,
        200,
        ['Content-Type' => 'text/html; charset=UTF-8'],
    );
});

Route::get('/health', function () {
    return response()->json([
        'name' => 'RentreBien API',
        'status' => 'ok',
    ]);
});

Route::get('/yelo/stations', [YeloController::class, 'stations']);
Route::get('/yelo/stations/nearby', [YeloController::class, 'nearbyStations']);

Route::get('/bus/stops', [BusController::class, 'stops']);
Route::get('/bus/stops/nearby', [BusController::class, 'nearbyStops']);

Route::get('/itineraire', [ItineraireController::class, 'calculer']);
