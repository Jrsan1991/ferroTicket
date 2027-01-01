<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PERMISOS = ['bitacora.ver', 'bitacora.exportar', 'alertas.ver', 'alertas.gestionar'];

    /**
     * Ejecuta las migraciones: crea el rol Auditor en una base que ya tiene roles.
     *
     * En una instalación nueva todavía no hay ninguno y lo hace RolSeeder.
     */
    public function up(): void
    {
        if (! DB::table('roles')->exists()) {
            return;
        }

        $idRol = DB::table('roles')->where('nombre', 'Auditor')->value('id_rol') ?? DB::table('roles')->insertGetId([
            'nombre' => 'Auditor',
            'tipo_rol' => 'Auditor',
            'descripcion' => 'Responsable de seguridad y auditoría: bitácora, alertas e informes forenses',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'id_rol');

        foreach (self::PERMISOS as $clave) {
            [$modulo, $accion] = explode('.', $clave);

            DB::table('permisos')->insertOrIgnore([
                'clave' => $clave,
                'modulo' => $modulo,
                'accion' => $accion,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('rol_permiso')->insertOrIgnore([
                'id_rol' => $idRol,
                'id_permiso' => DB::table('permisos')->where('clave', $clave)->value('id_permiso'),
            ]);
        }
    }

    /**
     * Revierte las migraciones. El rol se conserva si ya tiene usuarios.
     */
    public function down(): void
    {
        DB::table('permisos')->whereIn('clave', ['bitacora.exportar', 'alertas.ver', 'alertas.gestionar'])->delete();

        DB::table('roles')
            ->where('nombre', 'Auditor')
            ->whereNotExists(fn ($usuarios) => $usuarios->from('usuarios')->whereColumn('usuarios.id_rol', 'roles.id_rol'))
            ->delete();
    }
};
