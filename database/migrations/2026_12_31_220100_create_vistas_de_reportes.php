<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ejecuta las migraciones: las vistas e índices que consultan los reportes.
     */
    public function up(): void
    {
        $this->borrarVistas();

        // Un boleto por fila de cada venta vigente. Una venta sin boletos conserva su fila:
        // así el importe del reporte siempre es el de la tabla de ventas.
        DB::statement(<<<'SQL'
            CREATE VIEW reporte_ventas_boletos AS
            SELECT ventas.id_venta, ventas.id_reserva, ventas.canal, ventas.fecha_venta, ventas.monto AS monto_venta,
                   reservas.codigo_reserva, reservas.monto_impuesto,
                   viajes.id_ruta,
                   boletos.id_boleto, boletos.precio, boletos.estado_boleto,
                   pasajeros.tipo_pasajero, pasajeros.tipo_documento,
                   SUBSTR(pasajeros.identificacion, 1, 2) AS prefijo_documento
            FROM ventas
            INNER JOIN reservas ON reservas.id_reserva = ventas.id_reserva
            INNER JOIN viajes ON viajes.id_viaje = reservas.id_viaje
            LEFT JOIN boletos ON boletos.id_reserva = ventas.id_reserva AND boletos.estado_boleto <> 'Reprogramado'
            LEFT JOIN pasajeros ON pasajeros.id_pasajero = boletos.id_pasajero
            WHERE ventas.estado = 'Registrada'
        SQL);

        // Los boletos que de verdad ocupan un asiento, por fecha de salida del viaje.
        DB::statement(<<<'SQL'
            CREATE VIEW reporte_boletos_ocupacion AS
            SELECT boletos.id_boleto, reservas.canal, pasajeros.tipo_pasajero,
                   viajes.id_viaje, viajes.id_ruta, viajes.fecha_hora_salida, viajes.estado_viaje
            FROM boletos
            INNER JOIN reservas ON reservas.id_reserva = boletos.id_reserva
            INNER JOIN viajes ON viajes.id_viaje = reservas.id_viaje
            INNER JOIN pasajeros ON pasajeros.id_pasajero = boletos.id_pasajero
            WHERE boletos.estado_boleto IN ('Emitido', 'Usado')
        SQL);

        Schema::table('ventas', fn (Blueprint $table) => $table->index('fecha_venta'));
        Schema::table('viajes', fn (Blueprint $table) => $table->index('fecha_hora_salida'));
        Schema::table('reservas', fn (Blueprint $table) => $table->index('id_viaje'));
        Schema::table('pagos', function (Blueprint $table) {
            $table->index('id_reserva');
            $table->index(['estado_pago', 'fecha_pago']);
        });
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        $this->borrarVistas();

        Schema::table('ventas', fn (Blueprint $table) => $table->dropIndex(['fecha_venta']));
        Schema::table('viajes', fn (Blueprint $table) => $table->dropIndex(['fecha_hora_salida']));
        Schema::table('reservas', fn (Blueprint $table) => $table->dropIndex(['id_viaje']));
        Schema::table('pagos', function (Blueprint $table) {
            $table->dropIndex(['id_reserva']);
            $table->dropIndex(['estado_pago', 'fecha_pago']);
        });
    }

    private function borrarVistas(): void
    {
        DB::statement('DROP VIEW IF EXISTS reporte_ventas_boletos');
        DB::statement('DROP VIEW IF EXISTS reporte_boletos_ocupacion');
    }
};
