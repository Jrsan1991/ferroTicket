<?php

use App\Models\AlertaSeguridad;
use App\Models\AtractivoTuristico;
use App\Models\Boleto;
use App\Models\IncidenciaOperativa;
use App\Models\Pago;
use App\Models\Reembolso;
use App\Models\Reserva;
use App\Models\Rol;
use App\Models\RutaFerroviaria;
use App\Models\Tarifa;
use App\Models\Usuario;
use App\Models\Viaje;
use Database\Seeders\RolSeeder;

/**
 * Petición que exige cada permiso del catálogo, sobre registros que no pertenecen al usuario.
 *
 * @return array{0: string, 1: string, 2?: array<string, mixed>} método, URL y datos
 */
function peticionQueExige(string $permiso): array
{
    return match ($permiso) {
        'usuarios.ver' => ['getJson', route('usuarios.index')],
        'usuarios.crear' => ['postJson', route('usuarios.store')],
        'usuarios.editar' => ['patchJson', route('usuarios.update', Usuario::factory()->create())],
        'usuarios.eliminar' => ['deleteJson', route('usuarios.destroy', Usuario::factory()->create())],
        'roles.ver' => ['getJson', route('roles.index')],
        'bitacora.ver' => ['getJson', route('bitacora.index')],
        'bitacora.exportar' => ['getJson', route('bitacora.informe', 'csv')],
        'alertas.ver' => ['getJson', route('alertas.index')],
        'alertas.gestionar' => ['patchJson', route('alertas.update', AlertaSeguridad::factory()->create())],
        'rutas.crear' => ['postJson', route('rutas.store')],
        'rutas.editar' => ['patchJson', route('rutas.update', RutaFerroviaria::factory()->create())],
        'rutas.eliminar' => ['deleteJson', route('rutas.destroy', RutaFerroviaria::factory()->create())],
        'reservas.ver' => ['getJson', route('reservas.show', Reserva::factory()->create())],
        'reservas.editar' => ['patchJson', route('reservas.update', Reserva::factory()->create())],
        'boletos.ver' => ['getJson', route('boletos.show', Boleto::factory()->create())],
        'boletos.anular' => ['patchJson', route('boletos.update', Boleto::factory()->create())],
        'pagos.ver' => ['getJson', route('pagos.show', Pago::factory()->create())],
        'pagos.registrar' => ['postJson', route('pagos.store')],
        'pagos.editar' => ['patchJson', route('pagos.update', Pago::factory()->create())],
        'pagos.reembolsar' => ['putJson', route('reembolsos.update', Reembolso::factory()->create())],
        'validaciones.ver' => ['getJson', route('validaciones.index')],
        'validaciones.registrar' => ['postJson', route('validaciones.store')],
        'viajes.crear' => ['postJson', route('viajes.store')],
        'viajes.editar' => ['patchJson', route('viajes.update', Viaje::factory()->create())],
        'viajes.eliminar' => ['deleteJson', route('viajes.destroy', Viaje::factory()->create())],
        'tarifas.crear' => ['postJson', route('tarifas.store')],
        'tarifas.editar' => ['patchJson', route('tarifas.update', Tarifa::factory()->create())],
        'tarifas.eliminar' => ['deleteJson', route('tarifas.destroy', Tarifa::factory()->create())],
        'incidencias.ver' => ['getJson', route('incidencias.index')],
        'incidencias.crear' => ['postJson', route('incidencias.store')],
        'incidencias.editar' => ['patchJson', route('incidencias.update', IncidenciaOperativa::factory()->create())],
        'incidencias.eliminar' => ['deleteJson', route('incidencias.destroy', IncidenciaOperativa::factory()->create())],
        'notificaciones.enviar' => ['postJson', route('notificaciones.store')],
        'atractivos.crear' => ['postJson', route('atractivos.store')],
        'atractivos.editar' => ['patchJson', route('atractivos.update', AtractivoTuristico::factory()->create())],
        'atractivos.eliminar' => ['deleteJson', route('atractivos.destroy', AtractivoTuristico::factory()->create())],
        'atractivos.acreditar' => [
            'patchJson',
            route('atractivos.update', AtractivoTuristico::factory()->create(['estado' => 'Pendiente'])),
            ['estado' => 'Autorizado'],
        ],
        'ventas.registrar' => ['postJson', route('ventas.store')],
        'reportes.ver' => ['getJson', route('reportes.index')],
        'reportes.exportar' => ['getJson', route('reportes.exportar', 'json')],
        // No abre una ruta: amplía cuántos pasajeros admite una orden.
        'reservas.grupales' => ['postJson', route('reservas.store'), ['pasajeros' => array_fill(0, 11, [])]],
    };
}

// Matriz esperada de los diez perfiles: lo que no figura aquí debe responder 403.
test('each role can do exactly what the permission matrix grants', function (string $nombre, array $concedidos) {
    $this->seed(RolSeeder::class);
    $usuario = Usuario::factory()->for(Rol::where('nombre', $nombre)->sole(), 'rol')->create();

    $obtenidos = [];

    foreach (Rol::PERMISOS_DISPONIBLES as $permiso) {
        [$metodo, $url, $datos] = [...peticionQueExige($permiso), []];

        $respuesta = $this->actingAs($usuario)->{$metodo}($url, $datos);
        $estado = $respuesta->status();

        expect($estado)->toBeLessThan(500, "{$permiso} respondió {$estado}");

        $concedido = $permiso === 'reservas.grupales'
            ? $respuesta->json('errors.pasajeros') === null
            : $estado !== 403;

        if ($concedido) {
            $obtenidos[] = $permiso;
        }
    }

    expect($obtenidos)->toEqualCanonicalizing($concedidos);
})->with([
    'Turista' => ['Turista', []],
    'Administrador' => ['Administrador', Rol::PERMISOS_DISPONIBLES],
    'Operador' => ['Operador', [
        'viajes.crear', 'viajes.editar', 'viajes.eliminar',
        'tarifas.crear', 'tarifas.editar', 'tarifas.eliminar',
        'incidencias.ver', 'incidencias.crear', 'incidencias.editar', 'incidencias.eliminar',
        'notificaciones.enviar',
        'atractivos.crear', 'atractivos.editar', 'atractivos.eliminar', 'atractivos.acreditar',
    ]],
    'Seguridad' => ['Seguridad', ['incidencias.ver', 'incidencias.crear', 'incidencias.editar']],
    'Boleteria' => ['Boleteria', [
        'reservas.ver', 'reservas.editar', 'boletos.ver', 'boletos.anular',
        'pagos.ver', 'pagos.registrar', 'pagos.editar', 'ventas.registrar',
        // La taquilla también vende grupos, sin tener el permiso de agencia.
        'reservas.grupales',
    ]],
    'Control' => ['Control', ['boletos.ver', 'validaciones.ver', 'validaciones.registrar', 'incidencias.crear']],
    'Gestor' => ['Gestor', ['reservas.ver', 'boletos.ver', 'pagos.ver', 'reportes.ver', 'reportes.exportar']],
    'Financiero' => ['Financiero', [
        'tarifas.crear', 'tarifas.editar', 'tarifas.eliminar',
        'reservas.ver', 'boletos.ver', 'pagos.ver', 'pagos.registrar', 'pagos.editar', 'pagos.reembolsar',
        'reportes.ver', 'reportes.exportar',
    ]],
    'Agencia' => ['Agencia', ['reservas.grupales']],
    'Auditor' => ['Auditor', ['bitacora.ver', 'bitacora.exportar', 'alertas.ver', 'alertas.gestionar']],
]);
