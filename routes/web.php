<?php

use App\Http\Controllers\AbordajeController;
use App\Http\Controllers\AlertaSeguridadController;
use App\Http\Controllers\AtractivoTuristicoController;
use App\Http\Controllers\AvisoController;
use App\Http\Controllers\BitacoraAuditoriaController;
use App\Http\Controllers\BoletoController;
use App\Http\Controllers\BoletoDigitalController;
use App\Http\Controllers\CambioBoletoController;
use App\Http\Controllers\CapacidadViajeController;
use App\Http\Controllers\CatalogoTuristicoController;
use App\Http\Controllers\CobroController;
use App\Http\Controllers\CompraController;
use App\Http\Controllers\ConciliacionController;
use App\Http\Controllers\ConsentimientoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EstacionController;
use App\Http\Controllers\FacturaController;
use App\Http\Controllers\FrecuenciaController;
use App\Http\Controllers\IncidenciaOperativaController;
use App\Http\Controllers\InformeForenseController;
use App\Http\Controllers\ManifiestoController;
use App\Http\Controllers\MatrizPermisoController;
use App\Http\Controllers\NotificacionController;
use App\Http\Controllers\OrdenController;
use App\Http\Controllers\PagoController;
use App\Http\Controllers\PasajeroController;
use App\Http\Controllers\PasarelaSimuladaController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\ReembolsoController;
use App\Http\Controllers\ReglaDescuentoController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\ReporteProgramadoController;
use App\Http\Controllers\ReservaController;
use App\Http\Controllers\RolController;
use App\Http\Controllers\RutaFerroviariaController;
use App\Http\Controllers\SegundoFactorController;
use App\Http\Controllers\TarifaController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\ValidacionAbordajeController;
use App\Http\Controllers\VentaController;
use App\Http\Controllers\ViajeController;
use App\Http\Controllers\WebhookPagoController;
use App\Http\Middleware\RequiereConsentimientoLopdp;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Support\Facades\Route;

// Portada, vitrina y compra en línea: no requieren cuenta.
Route::get('/', PortalController::class)->name('home');
Route::get('catalogo-turistico', CatalogoTuristicoController::class)->name('catalogo.index');

Route::controller(CompraController::class)->prefix('comprar/{viaje}')->name('compra.')->group(function () {
    Route::get('/', 'show')->name('show');
    Route::post('bloqueo', 'bloquear')->middleware('throttle:30,1,bloqueo')->name('bloquear');
    Route::delete('bloqueo', 'liberar')->name('liberar');
    Route::post('cotizacion', 'cotizar')->middleware('throttle:60,1,cotizacion')->name('cotizar');
    Route::post('/', 'store')->middleware('throttle:10,1,compra')->name('store');
});

// Orden de un invitado: solo con el enlace firmado que recibió.
Route::controller(OrdenController::class)->middleware('signed')->prefix('ordenes/{reserva:codigo_reserva}')->name('ordenes.')->group(function () {
    Route::get('/', 'show')->name('show');
    Route::put('/', 'update')->name('update');
    Route::delete('/', 'destroy')->name('destroy');
});

// Pago, boletos y factura de un invitado, con sus propios enlaces firmados.
Route::middleware('signed')->prefix('ordenes/{reserva:codigo_reserva}')->name('ordenes.')->group(function () {
    Route::post('cobro', [CobroController::class, 'storeInvitado'])->middleware('throttle:10,1,cobro')->name('cobro');
    Route::get('boletos/{boleto:uuid}', [BoletoDigitalController::class, 'invitado'])->name('boletos.show');
    Route::get('boletos/{boleto:uuid}/pdf', [BoletoDigitalController::class, 'pdfInvitado'])->name('boletos.pdf');
    Route::get('factura/{formato}', [FacturaController::class, 'invitado'])->whereIn('formato', ['xml', 'ride'])->name('factura');
});

// Aviso de la pasarela: se autentica con su firma, sin sesión ni token CSRF.
Route::post('webhooks/pagos', WebhookPagoController::class)->middleware('throttle:120,1,webhook-pagos')->name('webhooks.pagos');

// Pasarela del entorno de pruebas (responde 404 en producción).
Route::controller(PasarelaSimuladaController::class)->middleware('signed')->prefix('pasarela-simulada/{transaccion:referencia}')->name('pasarela.')->group(function () {
    Route::get('/', 'show')->name('show');
    Route::post('/', 'store')->name('store');
});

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
    Route::put('reservas/{reserva}/pasajeros', [ReservaController::class, 'actualizarPasajeros'])->name('reservas.pasajeros.update');
    Route::post('reservas/{reserva}/cobro', [CobroController::class, 'store'])
        ->middleware([RequiereConsentimientoLopdp::class, 'throttle:10,1,cobro'])
        ->name('reservas.cobro');
    Route::get('reservas/{reserva}/factura/{formato}', [FacturaController::class, 'show'])
        ->whereIn('formato', ['xml', 'ride'])
        ->name('reservas.factura');

    Route::get('conciliacion', ConciliacionController::class)->name('conciliacion.index');
    Route::post('facturas/{factura}/reintentar', [FacturaController::class, 'reintentar'])->name('facturas.reintentar');
    Route::apiResource('reembolsos', ReembolsoController::class)
        ->only(['store', 'update']);

    Route::apiResource('pasajeros', PasajeroController::class)
        ->only(['index', 'show', 'update']);
    Route::get('pasajeros/{pasajero}/respaldo', [PasajeroController::class, 'respaldo'])->name('pasajeros.respaldo');

    Route::get('taquilla', [VentaController::class, 'create'])->name('taquilla');
    Route::get('ventas', [VentaController::class, 'index'])->name('ventas.index');
    Route::post('ventas', [VentaController::class, 'store'])->name('ventas.store');

    Route::apiResource('boletos', BoletoController::class)
        ->only(['index', 'show', 'update']);
    Route::get('boletos/{boleto}/digital', [BoletoDigitalController::class, 'show'])->name('boletos.digital');
    Route::get('boletos/{boleto}/pdf', [BoletoDigitalController::class, 'pdf'])->name('boletos.pdf');
    Route::post('boletos/{boleto}/reprogramacion', [CambioBoletoController::class, 'store'])->name('boletos.reprogramacion.store');

    Route::prefix('abordaje')->name('abordaje.')->controller(AbordajeController::class)->group(function () {
        Route::get('/', 'escaner')->name('escaner');
        Route::get('padron/{viaje}', 'padron')->name('padron');
        Route::post('sincronizar', 'sincronizar')->middleware('throttle:60,1,abordaje-sincronizar')->name('sincronizar');
    });

    Route::get('viajes/{viaje}/manifiesto', ManifiestoController::class)->name('viajes.manifiesto');
    Route::post('incidencias/{incidencia}/reembolsos', [IncidenciaOperativaController::class, 'reembolsar'])
        ->middleware('throttle:30,1,incidencias-reembolsos')
        ->name('incidencias.reembolsos');

    Route::get('avisos', [AvisoController::class, 'index'])->name('avisos.index');
    Route::post('avisos/{envio}/reenviar', [AvisoController::class, 'reenviar'])
        ->middleware('throttle:30,1,avisos-reenviar')
        ->name('avisos.reenviar');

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

    Route::get('bitacora/informe/{formato}', InformeForenseController::class)
        ->whereIn('formato', ['pdf', 'csv'])
        ->middleware('throttle:10,1,informe-forense')
        ->name('bitacora.informe');
    Route::post('bitacora/verificar', [BitacoraAuditoriaController::class, 'verificar'])
        ->middleware('throttle:10,1,bitacora-verificar')
        ->name('bitacora.verificar');
    // La bitácora es de solo adición: estas rutas existen para negar el intento y anotarlo.
    Route::match(['put', 'patch', 'delete'], 'bitacora/{registro}', [BitacoraAuditoriaController::class, 'inmutable'])
        ->name('bitacora.inmutable');
    Route::apiResource('bitacora', BitacoraAuditoriaController::class)
        ->only(['index', 'show'])
        ->parameters(['bitacora' => 'registro']);

    Route::prefix('seguridad')->name('alertas.')->controller(AlertaSeguridadController::class)->group(function () {
        Route::get('alertas', 'index')->name('index');
        Route::get('alertas/{alerta}', 'show')->name('show');
        Route::patch('alertas/{alerta}', 'update')->name('update');
        Route::put('reglas/{regla}', 'regla')->name('reglas.update');
    });

    Route::get('reportes', [ReporteController::class, 'index'])->name('reportes.index');
    Route::get('reportes/exportar/{formato}', [ReporteController::class, 'exportar'])
        ->whereIn('formato', ['pdf', 'xlsx', 'json'])
        ->middleware('throttle:30,1,reportes-exportar')
        ->name('reportes.exportar');

    Route::prefix('reportes/programados')->name('reportes.programados.')->controller(ReporteProgramadoController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('{programado}', 'update')->name('update');
        Route::patch('{programado}/estado', 'estado')->name('estado');
        Route::post('{programado}/enviar', 'enviar')->middleware('throttle:10,1,reportes-enviar')->name('enviar');
        Route::delete('{programado}', 'destroy')->name('destroy');
    });
});

require __DIR__.'/settings.php';
