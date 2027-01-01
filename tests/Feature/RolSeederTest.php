<?php

use App\Models\AtractivoTuristico;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\RutaFerroviaria;
use App\Models\Usuario;
use App\Models\Viaje;
use Database\Seeders\RolSeeder;

test('rol seeder creates the base roles', function () {
    $this->seed(RolSeeder::class);

    expect(Rol::pluck('nombre')->all())->toEqualCanonicalizing([
        'Turista', 'Administrador', 'Operador', 'Seguridad', 'Boleteria', 'Control', 'Gestor', 'Financiero', 'Agencia', 'Auditor',
    ])->and(Permiso::pluck('clave')->all())->toEqualCanonicalizing(Rol::PERMISOS_DISPONIBLES);
});

test('rol seeder lets the operator manage trips', function () {
    $this->seed(RolSeeder::class);

    $operador = Usuario::factory()->for(Rol::where('nombre', 'Operador')->sole(), 'rol')->create();
    $viaje = Viaje::factory()->create();
    $atractivo = AtractivoTuristico::factory()->create();

    expect($operador->can('create', Viaje::class))->toBeTrue()
        ->and($operador->can('update', $viaje))->toBeTrue()
        ->and($operador->can('delete', $viaje))->toBeTrue()
        ->and($operador->can('create', AtractivoTuristico::class))->toBeTrue()
        ->and($operador->can('update', $atractivo))->toBeTrue()
        ->and($operador->can('delete', $atractivo))->toBeTrue()
        ->and($operador->can('acreditar', AtractivoTuristico::class))->toBeTrue()
        ->and($operador->can('create', RutaFerroviaria::class))->toBeFalse();
});

test('rol seeder adds missing permissions to an existing role without removing others', function () {
    Rol::factory()->create(['nombre' => 'Operador', 'permisos' => ['rutas.editar', 'viajes.crear']]);

    $this->seed(RolSeeder::class);

    expect(Rol::where('nombre', 'Operador')->sole()->permisos)->toEqualCanonicalizing([
        'rutas.editar', 'viajes.crear', 'viajes.editar', 'viajes.eliminar',
        'tarifas.crear', 'tarifas.editar', 'tarifas.eliminar',
        'incidencias.ver', 'incidencias.crear', 'incidencias.editar', 'incidencias.eliminar',
        'notificaciones.enviar',
        'atractivos.crear', 'atractivos.editar', 'atractivos.eliminar', 'atractivos.acreditar',
    ]);
});

test('rol seeder can run more than once without duplicating roles', function () {
    $this->seed(RolSeeder::class);
    $this->seed(RolSeeder::class);

    expect(Rol::count())->toBe(10)
        ->and(Permiso::count())->toBe(count(Rol::PERMISOS_DISPONIBLES));
});
