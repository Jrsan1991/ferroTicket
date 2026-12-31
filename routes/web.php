<?php

use App\Http\Controllers\AtractivoTuristicoController;
use App\Http\Controllers\BitacoraAuditoriaController;
use App\Http\Controllers\BoletoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\IncidenciaOperativaController;
use App\Http\Controllers\NotificacionController;
use App\Http\Controllers\PagoController;
use App\Http\Controllers\PasajeroController;
use App\Http\Controllers\ReservaController;
use App\Http\Controllers\RolController;
use App\Http\Controllers\RutaFerroviariaController;
use App\Http\Controllers\TarifaController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\ValidacionAbordajeController;
use App\Http\Controllers\ViajeController;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::resource('usuarios', UsuarioController::class)
        ->middlewareFor(['store', 'update'], HandlePrecognitiveRequests::class);

    Route::apiResource('roles', RolController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['roles' => 'rol']);

    Route::apiResource('rutas', RutaFerroviariaController::class)
        ->parameters(['rutas' => 'ruta']);

    Route::apiResource('viajes', ViajeController::class);

    Route::apiResource('atractivos', AtractivoTuristicoController::class)
        ->parameters(['atractivos' => 'atractivo']);

    Route::apiResource('tarifas', TarifaController::class);

    Route::resource('reservas', ReservaController::class)
        ->except(['edit', 'destroy']);

    Route::apiResource('pasajeros', PasajeroController::class)
        ->only(['index', 'show', 'update']);

    Route::apiResource('boletos', BoletoController::class)
        ->only(['index', 'show', 'update']);

    Route::apiResource('pagos', PagoController::class)
        ->except(['destroy']);

    Route::apiResource('validaciones', ValidacionAbordajeController::class)
        ->only(['index', 'show', 'store'])
        ->parameters(['validaciones' => 'validacion']);

    Route::apiResource('incidencias', IncidenciaOperativaController::class)
        ->parameters(['incidencias' => 'incidencia']);

    Route::apiResource('notificaciones', NotificacionController::class)
        ->parameters(['notificaciones' => 'notificacion']);

    Route::apiResource('bitacora', BitacoraAuditoriaController::class)
        ->only(['index', 'show'])
        ->parameters(['bitacora' => 'registro']);
});

require __DIR__.'/settings.php';
