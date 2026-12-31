<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ejecuta las migraciones.
     *
     * La orden guarda el estado de su cobro, una clave que impide crearla dos veces y
     * los datos con los que se factura.
     */
    public function up(): void
    {
        Schema::table('reservas', function (Blueprint $table) {
            $table->string('clave_idempotencia', 64)->nullable();
            $table->string('estado_cobro', 15)->default('SinIniciar'); // SinIniciar, EnCurso, Aprobado, Rechazado
            $table->string('motivo_cancelacion', 15)->nullable(); // Vencida, PagoRechazado
            $table->string('fiscal_tipo_identificacion', 15)->nullable(); // Cedula, Ruc, Pasaporte, ConsumidorFinal
            $table->string('fiscal_identificacion', 20)->nullable();
            $table->string('fiscal_razon_social', 300)->nullable();
            $table->string('fiscal_direccion', 300)->nullable();

            $table->unique('clave_idempotencia');
            $table->index('id_usuario');
        });

        DB::table('reservas')->where('estado_reserva', 'Confirmada')->update(['estado_cobro' => 'Aprobado']);
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::table('reservas', function (Blueprint $table) {
            $table->dropUnique(['clave_idempotencia']);
            $table->dropIndex(['id_usuario']);
            $table->dropColumn([
                'clave_idempotencia', 'estado_cobro', 'motivo_cancelacion',
                'fiscal_tipo_identificacion', 'fiscal_identificacion', 'fiscal_razon_social', 'fiscal_direccion',
            ]);
        });
    }
};
