<?php

namespace Database\Seeders;

use App\Models\Permiso;
use App\Models\Rol;
use Illuminate\Database\Seeder;

class RolSeeder extends Seeder
{
    /**
     * Puebla el catálogo de permisos y los perfiles base del sistema.
     *
     * Los roles existentes reciben los permisos base faltantes sin perder los otorgados posteriormente.
     */
    public function run(): void
    {
        foreach (Rol::PERMISOS_DISPONIBLES as $clave) {
            Permiso::deClave($clave);
        }

        foreach ($this->roles() as $nombre => ['descripcion' => $descripcion, 'permisos' => $permisos]) {
            $rol = Rol::firstOrCreate(
                ['nombre' => $nombre],
                ['tipo_rol' => $nombre, 'descripcion' => $descripcion, 'permisos' => $permisos],
            );

            if (! $rol->wasRecentlyCreated && array_diff($permisos, $rol->permisos) !== []) {
                $rol->asignarPrivilegios([...$rol->permisos, ...$permisos]);
            }
        }
    }

    /**
     * Los roles base indexados por nombre.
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
                    'atractivos.crear', 'atractivos.editar', 'atractivos.eliminar', 'atractivos.acreditar',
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
                    'ventas.registrar',
                ],
            ],
            'Control' => [
                'descripcion' => 'Usuario con permisos de control',
                'permisos' => ['boletos.ver', 'validaciones.ver', 'validaciones.registrar', 'incidencias.crear'],
            ],
            'Gestor' => [
                'descripcion' => 'Gestor institucional (GAD): consulta reservas, boletos, pagos y reportes',
                'permisos' => ['reservas.ver', 'boletos.ver', 'pagos.ver', 'reportes.ver', 'reportes.exportar'],
            ],
            'Financiero' => [
                'descripcion' => 'Personal administrativo y financiero: tarifas y pagos',
                'permisos' => [
                    'tarifas.crear', 'tarifas.editar', 'tarifas.eliminar',
                    'reservas.ver', 'boletos.ver',
                    'pagos.ver', 'pagos.registrar', 'pagos.editar', 'pagos.reembolsar',
                    'reportes.ver', 'reportes.exportar',
                ],
            ],
            'Agencia' => [
                'descripcion' => 'Agencia turística autorizada a comprar cupos en grupo',
                'permisos' => ['reservas.grupales'],
            ],
            'Auditor' => [
                'descripcion' => 'Responsable de seguridad y auditoría: bitácora, alertas e informes forenses',
                'permisos' => ['bitacora.ver', 'bitacora.exportar', 'alertas.ver', 'alertas.gestionar'],
            ],
        ];
    }
}
