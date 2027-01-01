<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Alertas de seguridad (RF-09.3): las reglas con sus umbrales, las alertas y la bitácora de
 * respuesta de cada una.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reglas_alerta', function (Blueprint $table) {
            $table->id('id_regla');
            $table->string('clave', 30)->unique();
            $table->string('nombre', 80);
            $table->string('descripcion');
            $table->unsignedSmallInteger('umbral');
            $table->unsignedSmallInteger('ventana_minutos');
            $table->string('severidad', 10); // Baja, Media, Alta, Crítica
            $table->boolean('activa')->default(true);
            $table->timestamps();
        });

        Schema::create('alertas_seguridad', function (Blueprint $table) {
            $table->id('id_alerta');
            $table->string('regla', 30);
            $table->string('severidad', 10);
            $table->string('estado', 12)->default('Nueva'); // Nueva, En revisión, Resuelta
            $table->string('titulo', 120);
            $table->string('descripcion', 500);
            // Agrupa las repeticiones: la IP, la cuenta o el usuario del que vienen.
            $table->string('clave', 150);
            $table->string('direccion_ip', 45)->nullable();
            $table->foreignId('id_usuario')->nullable()->constrained('usuarios', 'id_usuario')->nullOnDelete();
            $table->unsignedInteger('ocurrencias')->default(1);
            $table->dateTime('detectada_en');
            $table->dateTime('ultima_deteccion_en');
            $table->dateTime('resuelta_en')->nullable();
            $table->foreignId('resuelta_por')->nullable()->constrained('usuarios', 'id_usuario')->nullOnDelete();
            $table->timestamps();

            $table->index(['estado', 'severidad']);
            $table->index(['regla', 'clave']);
        });

        Schema::create('seguimientos_alerta', function (Blueprint $table) {
            $table->id('id_seguimiento');
            $table->foreignId('id_alerta')->constrained('alertas_seguridad', 'id_alerta')->cascadeOnDelete();
            $table->foreignId('id_usuario')->nullable()->constrained('usuarios', 'id_usuario')->nullOnDelete();
            $table->string('estado_anterior', 12);
            $table->string('estado_nuevo', 12);
            $table->string('nota', 500)->nullable();
            $table->dateTime('created_at');
        });

        // Umbrales de partida; se cambian desde el panel de alertas.
        DB::table('reglas_alerta')->insert(array_map(
            fn (array $regla): array => [...$regla, 'created_at' => now(), 'updated_at' => now()],
            [
                ['clave' => 'fuerza_bruta', 'nombre' => 'Fuerza bruta', 'descripcion' => 'Accesos fallidos desde una misma dirección IP.', 'umbral' => 5, 'ventana_minutos' => 15, 'severidad' => 'Alta'],
                ['clave' => 'cuenta_bloqueada', 'nombre' => 'Cuenta bloqueada', 'descripcion' => 'Una cuenta se bloqueó por intentos fallidos.', 'umbral' => 1, 'ventana_minutos' => 60, 'severidad' => 'Media'],
                ['clave' => 'qr_fraudulento', 'nombre' => 'QR falso o alterado', 'descripcion' => 'Se leyó un QR que no firmó el sistema.', 'umbral' => 1, 'ventana_minutos' => 60, 'severidad' => 'Alta'],
                ['clave' => 'abordaje_rechazado', 'nombre' => 'Rechazos reiterados al abordar', 'descripcion' => 'Lecturas rechazadas seguidas en un mismo puesto de control.', 'umbral' => 5, 'ventana_minutos' => 10, 'severidad' => 'Media'],
                ['clave' => 'acceso_denegado', 'nombre' => 'Accesos sin permiso', 'descripcion' => 'Peticiones repetidas a funciones que el rol no permite.', 'umbral' => 10, 'ventana_minutos' => 10, 'severidad' => 'Media'],
                ['clave' => 'bitacora_alterada', 'nombre' => 'Bitácora alterada', 'descripcion' => 'Intento de cambiar o borrar la bitácora, o cadena de integridad rota.', 'umbral' => 1, 'ventana_minutos' => 60, 'severidad' => 'Crítica'],
            ],
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('seguimientos_alerta');
        Schema::dropIfExists('alertas_seguridad');
        Schema::dropIfExists('reglas_alerta');
    }
};
