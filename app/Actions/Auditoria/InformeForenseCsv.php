<?php

namespace App\Actions\Auditoria;

use App\Models\BitacoraAuditoria;
use Carbon\CarbonInterface;
use Illuminate\Support\LazyCollection;
use RuntimeException;

/**
 * Las trazas del informe forense en CSV: una sola tabla con el resumen, cada evento con sus
 * valores completos y su sello, las alertas y los consentimientos.
 *
 * @phpstan-import-type Informe from InformeForense
 */
class InformeForenseCsv
{
    private const COLUMNAS = [
        'Tipo', 'Fecha (Ecuador)', 'Usuario', 'Módulo', 'Acción', 'Entidad', 'ID', 'Dirección IP',
        'Navegador', 'Valores anteriores', 'Valores nuevos', 'Sello anterior', 'Sello',
    ];

    /**
     * @param  Informe  $informe
     * @param  LazyCollection<int, BitacoraAuditoria>  $evidencias
     */
    public function __invoke(array $informe, LazyCollection $evidencias): string
    {
        $archivo = fopen('php://temp', 'r+') ?: throw new RuntimeException('No se pudo preparar el archivo CSV.');
        // La marca inicial hace que Excel lea bien las tildes.
        fwrite($archivo, "\xEF\xBB\xBF");
        $this->escribir($archivo, self::COLUMNAS);

        $cadena = $informe['cadena'];
        $this->escribir($archivo, [
            'Integridad',
            $this->fecha($informe['generado_en']),
            $informe['generado_por'],
            'Seguridad',
            $cadena['integra'] ? 'Cadena íntegra' : 'Cadena comprometida',
            'Bitacora',
            $cadena['falla']['id_bitacora'] ?? '',
            '',
            '',
            '',
            $cadena['falla']['motivo'] ?? "{$cadena['revisados']} registros verificados",
            '',
            $cadena['sello'],
        ]);

        foreach ($evidencias as $registro) {
            $this->escribir($archivo, [
                'Evento',
                $this->fecha($registro->created_at),
                $registro->usuario === null ? ($registro->id_usuario ?? 'Sistema') : "{$registro->usuario->name} (#{$registro->id_usuario})",
                $registro->modulo,
                $registro->accion,
                $registro->entidad,
                $registro->id_entidad,
                $registro->direccion_ip,
                $registro->user_agent,
                // Tal como se guardaron, sin volver a codificarlos.
                $registro->getRawOriginal('valores_anteriores'),
                $registro->getRawOriginal('valores_nuevos'),
                $registro->hash_anterior,
                $registro->hash,
            ]);
        }

        foreach ($informe['alertas'] as $alerta) {
            $this->escribir($archivo, [
                'Alerta', $this->fecha($alerta->detectada_en), $alerta->id_usuario, 'Seguridad',
                "{$alerta->severidad} · {$alerta->estado}", 'AlertaSeguridad', $alerta->id_alerta, $alerta->direccion_ip,
                '', '', "{$alerta->titulo}: {$alerta->descripcion} ({$alerta->ocurrencias} veces)", '', '',
            ]);
        }

        foreach ($informe['consentimientos'] as $consentimiento) {
            $this->escribir($archivo, [
                'Consentimiento', $this->fecha($consentimiento->aceptado_en),
                "{$consentimiento->usuario->name} (#{$consentimiento->id_usuario})", 'Privacidad',
                'Aceptó la política de datos', 'ConsentimientoLopdp', $consentimiento->id_consentimiento,
                $consentimiento->direccion_ip, $consentimiento->user_agent, '', "versión {$consentimiento->version}", '', '',
            ]);
        }

        rewind($archivo);
        $contenido = (string) stream_get_contents($archivo);
        fclose($archivo);

        return $contenido;
    }

    /**
     * @param  resource  $archivo
     * @param  list<mixed>  $fila
     */
    private function escribir($archivo, array $fila): void
    {
        fputcsv($archivo, array_map($this->neutralizar(...), $fila), escape: '');
    }

    /**
     * Una hoja de cálculo ejecutaría como fórmula lo que empiece así, y el navegador o lo
     * escrito en un formulario vienen de fuera.
     */
    private function neutralizar(mixed $valor): string
    {
        $texto = (string) $valor;

        return preg_match('/^[=+\-@\t\r]/', $texto) === 1 ? "'{$texto}" : $texto;
    }

    private function fecha(CarbonInterface $fecha): string
    {
        return $fecha->copy()->setTimezone(config('ferrocarril.zona_horaria'))->format('Y-m-d H:i:s');
    }
}
