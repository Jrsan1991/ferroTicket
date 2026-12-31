<?php

use App\Actions\Boletos\FirmaBoleto;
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
     * Cada boleto recibe un identificador irrepetible y la firma de su código QR. Se
     * añaden además los índices con los que se consultan.
     */
    public function up(): void
    {
        Schema::table('boletos', function (Blueprint $table) {
            $table->string('uuid', 36)->nullable();
            $table->string('firma', 64)->nullable();

            $table->unique('uuid');
            $table->index('id_reserva');
        });

        Schema::table('pasajeros', function (Blueprint $table) {
            $table->index('identificacion');
        });

        $boletos = DB::table('boletos')
            ->join('reservas', 'reservas.id_reserva', '=', 'boletos.id_reserva')
            ->select('boletos.id_boleto', 'boletos.id_pasajero', 'boletos.estado_boleto', 'reservas.id_viaje')
            ->get();

        foreach ($boletos as $boleto) {
            $uuid = (string) Str::uuid();

            DB::table('boletos')->where('id_boleto', $boleto->id_boleto)->update([
                'uuid' => $uuid,
                'firma' => $boleto->estado_boleto === 'Pendiente'
                    ? null
                    : FirmaBoleto::firmar($uuid, (int) $boleto->id_viaje, (int) $boleto->id_pasajero),
            ]);
        }
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::table('pasajeros', function (Blueprint $table) {
            $table->dropIndex(['identificacion']);
        });

        Schema::table('boletos', function (Blueprint $table) {
            $table->dropUnique(['uuid']);
            $table->dropIndex(['id_reserva']);
            $table->dropColumn(['uuid', 'firma']);
        });
    }
};
