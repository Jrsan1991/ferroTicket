<?php

use App\Http\Controllers\AtractivoTuristicoController;
use App\Http\Controllers\BitacoraAuditoriaController;
use App\Http\Controllers\BoletoController;
use App\Http\Controllers\CapacidadViajeController;
use App\Http\Controllers\CatalogoTuristicoController;
use App\Http\Controllers\ConsentimientoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EstacionController;
use App\Http\Controllers\FrecuenciaController;
use App\Http\Controllers\IncidenciaOperativaController;
use App\Http\Controllers\MatrizPermisoController;
use App\Http\Controllers\NotificacionController;
use App\Http\Controllers\PagoController;
use App\Http\Controllers\PasajeroController;
use App\Http\Controllers\ReglaDescuentoController;
use App\Http\Controllers\ReservaController;
use App\Http\Controllers\RolController;
use App\Http\Controllers\RutaFerroviariaController;
use App\Http\Controllers\SegundoFactorController;
use App\Http\Controllers\TarifaController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\ValidacionAbordajeController;
use App\Http\Controllers\ViajeController;
use App\Http\Middleware\RequiereConsentimientoLopdp;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

// Vitrina pública: no requiere cuenta.
Route::get('catalogo-turistico', CatalogoTuristicoController::class)->name('catalogo.index');

// Fuera del grupo "verified": el segundo factor y el consentimiento se piden antes que cualquier otra cosa.
Route::middleware('auth')->group(function () {
    Route::get('segundo-factor', [SegundoFactorController::class, 'show'])->name('segundo-factor.show');
    Route::post('segundo-factor', [SegundoFactorController::class, 'store'])
        ->middleware('throttle:6,1,segundo-factor')
        ->name('segundo-factor.store');
    Route::post('segundo-factor/reenviar', [SegundoFactorController::class, 'reenviar'])
        ->middleware('throttle:6,1,segundo-factor-reenvio')
        ->name('segundo-factor.reenviar');

    Route::post('consentimiento', [ConsentimientoController::class, 'store'])->name('consentimiento.store');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::resource('usuarios', UsuarioController::class)
        ->middlewareFor(['store', 'update'], HandlePrecognitiveRequests::class);

    // Antes del recurso, para que "matriz" no se interprete como el identificador de un rol.
    Route::get('roles/matriz', [MatrizPermisoController::class, 'edit'])->name('roles.matriz.edit');
    Route::put('roles/matriz', [MatrizPermisoController::class, 'update'])->name('roles.matriz.update');

    Route::apiResource('roles', RolController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['roles' => 'rol']);

    Route::apiResource('rutas', RutaFerroviariaController::class)
        ->parameters(['rutas' => 'ruta']);

    Route::apiResource('estaciones', EstacionController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['estaciones' => 'estacion']);

    Route::apiResource('viajes', ViajeController::class);
    Route::get('viajes/{viaje}/vagones', [CapacidadViajeController::class, 'show'])->name('viajes.vagones.show');
    Route::put('viajes/{viaje}/vagones', [CapacidadViajeController::class, 'update'])->name('viajes.vagones.update');

    Route::apiResource('frecuencias', FrecuenciaController::class)
        ->only(['store', 'destroy']);

    Route::apiResource('atractivos', AtractivoTuristicoController::class)
        ->parameters(['atractivos' => 'atractivo']);

    // Debe ir antes del recurso para que "cotizar" no se tome como una tarifa.
    Route::get('tarifas/cotizar', [TarifaController::class, 'cotizar'])->name('tarifas.cotizar');
    Route::apiResource('tarifas', TarifaController::class);
    Route::apiResource('reglas-descuento', ReglaDescuentoController::class)
        ->only(['index', 'store', 'update'])
        ->parameters(['reglas-descuento' => 'regla']);

    Route::resource('reservas', ReservaController::class)
        ->except(['edit', 'destroy'])
        ->middlewareFor(['create', 'store'], RequiereConsentimientoLopdp::class);

    Route::apiResource('pasajeros', PasajeroController::class)
        ->only(['index', 'show', 'update']);

    Route::apiResource('boletos', BoletoController::class)
        ->only(['index', 'show', 'update']);

    Route::apiResource('pagos', PagoController::class)
        ->except(['destroy'])
        ->middlewareFor('store', RequiereConsentimientoLopdp::class);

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
