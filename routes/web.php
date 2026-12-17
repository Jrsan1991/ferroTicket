<?php

use App\Http\Controllers\AtractivoTuristicoController;
use App\Http\Controllers\RolController;
use App\Http\Controllers\RutaFerroviariaController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\ViajeController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');

    Route::apiResource('usuarios', UsuarioController::class);

    Route::apiResource('roles', RolController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['roles' => 'rol']);

    Route::apiResource('rutas', RutaFerroviariaController::class)
        ->parameters(['rutas' => 'ruta']);

    Route::apiResource('viajes', ViajeController::class);

    Route::apiResource('atractivos', AtractivoTuristicoController::class)
        ->parameters(['atractivos' => 'atractivo']);
});

require __DIR__.'/settings.php';
