<?php

namespace Database\Seeders;

use App\Models\Rol;
use Illuminate\Database\Seeder;

class RolSeeder extends Seeder
{
    /**
     * Seed the application's base roles.
     *
     * Existing roles receive any missing base permissions without losing the ones granted later.
     */
    public function run(): void
    {
        foreach ($this->roles() as $nombre => ['descripcion' => $descripcion, 'permisos' => $permisos]) {
            $rol = Rol::firstOrCreate(
                ['nombre' => $nombre],
                ['tipo_rol' => $nombre, 'descripcion' => $descripcion, 'permisos' => $permisos],
            );

            if (! $rol->wasRecentlyCreated && array_diff($permisos, $rol->permisos ?? []) !== []) {
                $rol->asignarPrivilegios([...$rol->permisos ?? [], ...$permisos]);
            }
        }
    }

    /**
     * The base roles keyed by name.
     *
     * @return array<string, array{descripcion: string, permisos: array<int, string>}>
     */
    private function roles(): array
    {
        return [
            'Turista' => [
                'descripcion' => 'Usuario registrado desde el sitio web',
                'permisos' => [],
            ],
            'Administrador' => [
                'descripcion' => 'Usuario con permisos de administrador',
                'permisos' => [],
            ],
            'Operador' => [
                'descripcion' => 'Usuario con permisos de operador',
                'permisos' => [
                    'viajes.crear', 'viajes.editar', 'viajes.eliminar',
                    'tarifas.crear', 'tarifas.editar', 'tarifas.eliminar',
                    'incidencias.ver', 'incidencias.crear', 'incidencias.editar', 'incidencias.eliminar',
                    'notificaciones.enviar',
                ],
            ],
            'Seguridad' => [
                'descripcion' => 'Usuario con permisos de seguridad',
                'permisos' => ['incidencias.ver', 'incidencias.crear', 'incidencias.editar'],
            ],
            'Boleteria' => [
                'descripcion' => 'Usuario con permisos de boleteria',
                'permisos' => [
                    'reservas.ver', 'reservas.editar',
                    'boletos.ver', 'boletos.anular',
                    'pagos.ver', 'pagos.registrar', 'pagos.editar',
                ],
            ],
            'Control' => [
                'descripcion' => 'Usuario con permisos de control',
                'permisos' => ['boletos.ver', 'validaciones.ver', 'validaciones.registrar', 'incidencias.crear'],
            ],
        ];
    }
}
