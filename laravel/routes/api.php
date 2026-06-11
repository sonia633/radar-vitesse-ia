<?php

use App\Http\Controllers\InfractionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Routes API — Radar d'intersection
|--------------------------------------------------------------------------
| À fusionner dans routes/api.php de votre projet Laravel.
| Préfixe automatique "/api".
*/

// Réception des infractions envoyées par le script Python.
Route::post('/infractions', [InfractionController::class, 'store']);

// Flux consommé par le dashboard (polling).
Route::get('/infractions', [InfractionController::class, 'latest']);
