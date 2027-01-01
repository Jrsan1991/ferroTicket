<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cambios de fecha y anulaciones (RF-06.3): cada boleto conserva el viaje para el que se
 * firmó, un pasajero puede tener varios boletos pero solo uno vigente y todo cambio
 * queda en el historial.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('boletos', function (Blueprint $table) {
            // El viaje del boleto. Deja de coincidir con el de la reserva al reprogramarlo.
            $table->unsignedBigInteger('id_viaje')->nullable()->index();
        });

        DB::table('boletos')->update([
            'id_viaje' => DB::raw('(SELECT reservas.id_viaje FROM reservas WHERE reservas.id_reserva = boletos.id_reserva)'),
        ]);

        Schema::table('boletos', function (Blueprint $table) {
            $table->dropUnique(['id_pasajero']);
            $table->index('id_pasajero');
        });

        // Un boleto reemplazado o anulado se conserva; nunca puede haber dos vigentes.
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX boletos_pasajero_vigente_unique ON boletos (id_pasajero)
            WHERE estado_boleto IN ('Pendiente', 'Emitido', 'Usado')
        SQL);

        Schema::create('historial_cambios_boleto', function (Blueprint $table) {
            $table->id('id_cambio');
            $table->foreignId('id_boleto')->constrained('boletos', 'id_boleto')->cascadeOnDelete();
            $table->foreignId('id_boleto_nuevo')->nullable()->constrained('boletos', 'id_boleto')->cascadeOnDelete();
            $table->string('tipo', 20); // Reprogramacion, Anulacion
            $table->string('motivo');
            $table->string('estado_anterior', 25);
            $table->string('estado_nuevo', 25);
            // Los códigos dejan ver qué QR quedó sin validez y cuál lo reemplazó.
            $table->string('codigo_anterior', 40);
            $table->string('codigo_nuevo', 40)->nullable();
            $table->unsignedBigInteger('id_viaje_anterior');
            $table->unsignedBigInteger('id_viaje_nuevo')->nullable();
            $table->string('asiento_anterior', 40)->nullable();
            $table->string('asiento_nuevo', 40)->nullable();
            // Vacío cuando lo hizo el sistema, como al vencer una orden.
            $table->foreignId('id_usuario')->nullable()->constrained('usuarios', 'id_usuario')->nullOnDelete();
            $table->dateTime('fecha_cambio')->index();
        });

        $this->recrearVistaDeOcupacion('boletos.id_viaje');
    }

    public function down(): void
    {
        $this->recrearVistaDeOcupacion('reservas.id_viaje');

        Schema::dropIfExists('historial_cambios_boleto');
        DB::statement('DROP INDEX IF EXISTS boletos_pasajero_vigente_unique');

        Schema::table('boletos', function (Blueprint $table) {
            $table->dropIndex(['id_pasajero']);
            // Falla a propósito si ya hay boletos reprogramados: revertir perdería el historial.
            $table->unique('id_pasajero');
            $table->dropIndex(['id_viaje']);
        });
        Schema::table('boletos', fn (Blueprint $table) => $table->dropColumn('id_viaje'));
    }

    /**
     * La ocupación cuenta cada asiento en el viaje del boleto, no en el de la orden.
     */
    private function recrearVistaDeOcupacion(string $columnaViaje): void
    {
        DB::statement('DROP VIEW IF EXISTS reporte_boletos_ocupacion');
        DB::statement(<<<SQL
            CREATE VIEW reporte_boletos_ocupacion AS
            SELECT boletos.id_boleto, reservas.canal, pasajeros.tipo_pasajero,
                   viajes.id_viaje, viajes.id_ruta, viajes.fecha_hora_salida, viajes.estado_viaje
            FROM boletos
            INNER JOIN reservas ON reservas.id_reserva = boletos.id_reserva
            INNER JOIN viajes ON viajes.id_viaje = {$columnaViaje}
            INNER JOIN pasajeros ON pasajeros.id_pasajero = boletos.id_pasajero
            WHERE boletos.estado_boleto IN ('Emitido', 'Usado')
        SQL);
    }
};
