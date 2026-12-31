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
     * La reserva es la orden de compra: agrupa pasajeros y asientos con su estado y
     * sus totales. Puede no tener usuario cuando se compra como invitado o en taquilla.
     */
    public function up(): void
    {
        Schema::table('reservas', function (Blueprint $table) {
            $table->unsignedBigInteger('id_usuario')->nullable()->change();
        });

        Schema::table('reservas', function (Blueprint $table) {
            $table->string('canal', 15)->default('Web'); // Web, Agencia, Taquilla
            $table->string('tipo_orden', 15)->default('Individual'); // Individual, Grupal
            $table->decimal('subtotal', 10, 2)->default(0);
            $table->decimal('total_descuento', 10, 2)->default(0);
            $table->decimal('porcentaje_impuesto', 5, 2)->default(0);
            $table->decimal('monto_impuesto', 10, 2)->default(0);
            $table->string('nombre_contacto', 120)->nullable();
            $table->string('correo_contacto', 150)->nullable();
            $table->string('telefono_contacto', 20)->nullable();
            // Aceptación de la política de datos de quien compra sin cuenta.
            $table->string('version_politica', 20)->nullable();
            $table->timestamp('politica_aceptada_en')->nullable();
            $table->string('ip_consentimiento', 45)->nullable();

            $table->index(['estado_reserva', 'fecha_expiracion']);
        });

        DB::table('reservas')->update(['subtotal' => DB::raw('monto_total')]);
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::table('reservas', function (Blueprint $table) {
            $table->dropIndex(['estado_reserva', 'fecha_expiracion']);
            $table->dropColumn([
                'canal', 'tipo_orden', 'subtotal', 'total_descuento', 'porcentaje_impuesto', 'monto_impuesto',
                'nombre_contacto', 'correo_contacto', 'telefono_contacto',
                'version_politica', 'politica_aceptada_en', 'ip_consentimiento',
            ]);
        });

        // Las órdenes de invitados impiden volver a exigir el usuario.
        if (! DB::table('reservas')->whereNull('id_usuario')->exists()) {
            Schema::table('reservas', function (Blueprint $table) {
                $table->unsignedBigInteger('id_usuario')->nullable(false)->change();
            });
        }
    }
};
