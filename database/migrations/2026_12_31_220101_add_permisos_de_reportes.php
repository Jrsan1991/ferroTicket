<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Ejecuta las migraciones: concede los reportes a los perfiles ya creados que los usan.
     *
     * En una instalación nueva todavía no hay roles y lo hace RolSeeder.
     */
    public function up(): void
    {
        $roles = DB::table('roles')->whereIn('nombre', ['Gestor', 'Financiero'])->pluck('id_rol');

        if ($roles->isEmpty()) {
            return;
        }

        foreach (['ver', 'exportar'] as $accion) {
            DB::table('permisos')->insertOrIgnore([
                'clave' => "reportes.{$accion}",
                'modulo' => 'reportes',
                'accion' => $accion,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $idPermiso = DB::table('permisos')->where('clave', "reportes.{$accion}")->value('id_permiso');

            foreach ($roles as $idRol) {
                DB::table('rol_permiso')->insertOrIgnore(['id_rol' => $idRol, 'id_permiso' => $idPermiso]);
            }
        }
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        DB::table('permisos')->where('modulo', 'reportes')->delete();
    }
};
