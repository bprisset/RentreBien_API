<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'name' => 'RentreBien API',
        'status' => 'ok',
        'api' => '/api/health',
    ]);
});
