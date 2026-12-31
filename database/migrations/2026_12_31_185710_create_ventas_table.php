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
     * Hay una venta por reserva pagada, venga de la web, de una agencia o de la taquilla.
     */
    public function up(): void
    {
        Schema::create('ventas', function (Blueprint $table) {
            $table->id('id_venta');
            $table->foreignId('id_reserva')
                ->unique()
                ->constrained('reservas', 'id_reserva')
                ->restrictOnDelete();
            $table->string('canal', 15); // Web, Agencia, Taquilla
            $table->foreignId('id_operador')
                ->nullable()
                ->constrained('usuarios', 'id_usuario')
                ->nullOnDelete(); // Quien cobró
            $table->string('caja', 30)->nullable();
            $table->string('metodo_pago', 30)->nullable();
            $table->decimal('monto', 10, 2);
            $table->string('estado', 15)->default('Registrada'); // Registrada, Anulada
            $table->dateTime('fecha_venta');
            $table->timestamps();

            $table->index(['canal', 'fecha_venta']);
            $table->index(['id_operador', 'fecha_venta']);
        });

        $this->registrarVentasExistentes();
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::dropIfExists('ventas');
    }

    /**
     * Crea la venta de las reservas que ya estaban confirmadas.
     */
    protected function registrarVentasExistentes(): void
    {
        foreach (DB::table('reservas')->where('estado_reserva', 'Confirmada')->get() as $reserva) {
            $pago = DB::table('pagos')
                ->where('id_reserva', $reserva->id_reserva)
                ->where('estado_pago', 'Aprobado')
                ->orderByDesc('id_pago')
                ->first();

            DB::table('ventas')->insert([
                'id_reserva' => $reserva->id_reserva,
                'canal' => 'Web',
                'id_operador' => $pago?->id_usuario,
                'metodo_pago' => $pago?->metodo_pago,
                'monto' => $reserva->monto_total,
                'fecha_venta' => $pago->fecha_pago ?? $reserva->updated_at ?? now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
};
