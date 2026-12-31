<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Ejecuta las migraciones.
     *
     * Los permisos que cada rol guardaba en la columna JSON pasan a las tablas normalizadas.
     */
    public function up(): void
    {
        Schema::create('permisos', function (Blueprint $table) {
            $table->id('id_permiso');
            $table->string('clave', 60)->unique();
            $table->string('modulo', 40)->index();
            $table->string('accion', 20);
            $table->timestamps();
        });

        Schema::create('rol_permiso', function (Blueprint $table) {
            $table->foreignId('id_rol')->constrained('roles', 'id_rol')->cascadeOnDelete();
            $table->foreignId('id_permiso')->constrained('permisos', 'id_permiso')->cascadeOnDelete();
            $table->primary(['id_rol', 'id_permiso']);
            $table->index('id_permiso');
        });

        foreach (DB::table('roles')->whereNotNull('permisos')->get(['id_rol', 'permisos']) as $rol) {
            foreach (json_decode($rol->permisos, true) ?: [] as $clave) {
                $idPermiso = DB::table('permisos')->where('clave', $clave)->value('id_permiso')
                    ?? DB::table('permisos')->insertGetId([
                        'clave' => $clave,
                        'modulo' => Str::before($clave, '.'),
                        'accion' => Str::after($clave, '.'),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ], 'id_permiso');

                DB::table('rol_permiso')->insertOrIgnore(['id_rol' => $rol->id_rol, 'id_permiso' => $idPermiso]);
            }
        }

        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn('permisos');
        });
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->json('permisos')->nullable();
        });

        DB::table('rol_permiso')
            ->join('permisos', 'permisos.id_permiso', '=', 'rol_permiso.id_permiso')
            ->get(['id_rol', 'clave'])
            ->groupBy('id_rol')
            ->each(fn ($permisos, $idRol) => DB::table('roles')
                ->where('id_rol', $idRol)
                ->update(['permisos' => $permisos->pluck('clave')->toJson()]));

        Schema::dropIfExists('rol_permiso');
        Schema::dropIfExists('permisos');
    }
};
