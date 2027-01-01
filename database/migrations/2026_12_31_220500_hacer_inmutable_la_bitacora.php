<?php

use App\Actions\Auditoria\CatalogoEventos;
use App\Actions\Auditoria\SelloBitacora;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La bitácora pasa a ser de solo adición (RF-09.1): cada registro lleva el sello SHA-256
 * encadenado, la base de datos rechaza cambiarlo o borrarlo y quedan los índices de las
 * consultas forenses (RF-09.2).
 *
 * Ojo: una migración posterior que rehaga esta tabla en SQLite se llevaría los
 * disparadores, y tendría que volver a crearlos.
 */
return new class extends Migration
{
    private const DISPARADORES = ['bitacora_sin_cambios', 'bitacora_sin_borrado', 'bitacora_sin_reemplazo'];

    public function up(): void
    {
        // La bitácora conserva quién actuó aunque la cuenta desaparezca: una cascada no puede reescribirla.
        Schema::table('bitacora_auditoria', function (Blueprint $table) {
            $table->dropForeign(['id_usuario']);
        });

        Schema::table('bitacora_auditoria', function (Blueprint $table) {
            $table->string('modulo', 30)->default(CatalogoEventos::GENERAL);
            $table->string('hash_anterior', 64)->nullable();
            $table->string('hash', 64)->nullable();
        });

        $this->sellarLoExistente();

        Schema::table('bitacora_auditoria', function (Blueprint $table) {
            // Un mismo antecesor no puede tener dos sucesores.
            $table->unique('hash_anterior');
            $table->index('created_at');
            $table->index(['id_usuario', 'created_at']);
            $table->index(['modulo', 'created_at']);
            $table->index(['accion', 'created_at']);
        });

        $this->prohibirCambios();
    }

    public function down(): void
    {
        foreach (self::DISPARADORES as $disparador) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$disparador}");
        }

        Schema::table('bitacora_auditoria', function (Blueprint $table) {
            $table->dropUnique(['hash_anterior']);
            $table->dropIndex(['created_at']);
            $table->dropIndex(['id_usuario', 'created_at']);
            $table->dropIndex(['modulo', 'created_at']);
            $table->dropIndex(['accion', 'created_at']);
        });

        Schema::table('bitacora_auditoria', function (Blueprint $table) {
            $table->dropColumn(['modulo', 'hash_anterior', 'hash']);
        });

        Schema::table('bitacora_auditoria', function (Blueprint $table) {
            $table->foreign('id_usuario')->references('id_usuario')->on('usuarios')->nullOnDelete();
        });
    }

    private function sellarLoExistente(): void
    {
        $anterior = SelloBitacora::ORIGEN;

        DB::table('bitacora_auditoria')->orderBy('id_bitacora')->chunkById(500, function ($filas) use (&$anterior) {
            foreach ($filas as $fila) {
                $datos = [...(array) $fila, 'modulo' => CatalogoEventos::moduloDe($fila->entidad)];
                $sello = SelloBitacora::calcular($datos, $anterior);

                DB::table('bitacora_auditoria')->where('id_bitacora', $fila->id_bitacora)->update([
                    'modulo' => $datos['modulo'],
                    'hash_anterior' => $anterior,
                    'hash' => $sello,
                ]);

                $anterior = $sello;
            }
        }, 'id_bitacora');
    }

    private function prohibirCambios(): void
    {
        $aviso = SelloBitacora::AVISO_INMUTABLE;

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER bitacora_sin_cambios BEFORE UPDATE ON bitacora_auditoria
                BEGIN SELECT RAISE(ABORT, '{$aviso}: no admite cambios.'); END");
            DB::unprepared("CREATE TRIGGER bitacora_sin_borrado BEFORE DELETE ON bitacora_auditoria
                BEGIN SELECT RAISE(ABORT, '{$aviso}: no admite borrados.'); END");
            // "INSERT OR REPLACE" sustituiría una fila sin disparar el de borrado.
            DB::unprepared("CREATE TRIGGER bitacora_sin_reemplazo BEFORE INSERT ON bitacora_auditoria
                WHEN EXISTS (SELECT 1 FROM bitacora_auditoria WHERE id_bitacora = NEW.id_bitacora)
                BEGIN SELECT RAISE(ABORT, '{$aviso}: no admite reemplazos.'); END");

            return;
        }

        DB::unprepared("CREATE TRIGGER bitacora_sin_cambios BEFORE UPDATE ON bitacora_auditoria
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$aviso}: no admite cambios.'");
        DB::unprepared("CREATE TRIGGER bitacora_sin_borrado BEFORE DELETE ON bitacora_auditoria
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$aviso}: no admite borrados.'");
    }
};
