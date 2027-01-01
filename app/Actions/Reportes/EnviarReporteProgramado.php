<?php

namespace App\Actions\Reportes;

use App\Mail\ReporteProgramadoCorreo;
use App\Models\BitacoraAuditoria;
use App\Models\EjecucionReporte;
use App\Models\ReporteProgramado;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Genera un reporte programado y lo envía a cada destinatario, dejando constancia de cada
 * entrega. Lo que falla queda pendiente y se reintenta con esperas cada vez mayores.
 */
class EnviarReporteProgramado
{
    private const TIPOS_DE_CONTENIDO = [
        'pdf' => 'application/pdf',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'json' => 'application/json',
    ];

    public function __construct(
        protected GenerarReporte $generar,
        protected ReportePdf $pdf,
        protected ReporteXlsx $xlsx,
        protected ReporteJson $json,
    ) {}

    /**
     * Abre una corrida del reporte y la intenta.
     *
     * @param  CarbonInterface  $programadaPara  Cuándo tocaba.
     */
    public function despachar(ReporteProgramado $programado, CarbonInterface $programadaPara): EjecucionReporte
    {
        [$desde, $hasta] = $programado->periodo(now());

        $ejecucion = $programado->ejecuciones()->create([
            'programada_para' => $programadaPara,
            'periodo_desde' => $desde->toDateString(),
            'periodo_hasta' => $hasta->toDateString(),
            'entregas' => array_map(
                fn (string $correo): array => ['correo' => $correo, 'enviado_en' => null, 'id_mensaje' => null, 'error' => null],
                $programado->destinatarios,
            ),
            // Apartada mientras se intenta, para que el reintento no la tome a la vez.
            'proximo_intento_en' => now()->addMinutes(10),
        ]);

        $this->intentar($ejecucion);

        return $ejecucion->refresh();
    }

    /**
     * Envía lo que le falte a una corrida.
     */
    public function intentar(EjecucionReporte $ejecucion): void
    {
        $programado = $ejecucion->programado()->with('usuario.rol')->firstOrFail();

        // Quien lo programó tiene que seguir pudiendo sacar esos datos.
        if (! $programado->usuario->activo || ! $programado->usuario->tienePermiso('reportes.exportar')) {
            $programado->update(['activo' => false, 'proximo_envio_en' => null]);
            $this->cerrar($ejecucion, EjecucionReporte::FALLIDO, 'La cuenta que lo programó ya no puede exportar reportes: se pausó.');

            return;
        }

        try {
            $archivo = $this->generarArchivo($programado, $ejecucion);
        } catch (Throwable $excepcion) {
            report($excepcion);
            $this->posponer($ejecucion, $excepcion->getMessage());

            return;
        }

        $entregas = $ejecucion->entregas;
        $errores = [];

        foreach ($entregas as $indice => $entrega) {
            if ($entrega['enviado_en'] !== null) {
                continue;
            }

            try {
                $acuse = Mail::to($entrega['correo'])->send(new ReporteProgramadoCorreo(
                    $programado->nombre,
                    $archivo['periodo'],
                    $archivo['resumen'],
                    $archivo['nombre'],
                    $archivo['contenido'],
                    self::TIPOS_DE_CONTENIDO[$programado->formato],
                ));
                $entregas[$indice] = [...$entrega, 'enviado_en' => now()->toIso8601String(), 'id_mensaje' => $acuse?->getMessageId(), 'error' => null];
                $programado->update(['ultimo_envio_en' => now()]);
            } catch (Throwable $excepcion) {
                $entregas[$indice] = [...$entrega, 'error' => Str::limit($excepcion->getMessage(), 300)];
                $errores[] = $excepcion->getMessage();
            }
        }

        $ejecucion->fill([
            'entregas' => $entregas,
            'nombre_archivo' => $archivo['nombre'],
            'bytes' => strlen($archivo['contenido']),
            'huella' => hash('sha256', $archivo['contenido']),
        ]);

        if ($errores === []) {
            $this->cerrar($ejecucion, EjecucionReporte::ENVIADO);

            return;
        }

        Log::warning('No se pudo enviar un reporte programado.', [
            'id_ejecucion' => $ejecucion->id_ejecucion,
            'error' => $errores[0],
        ]);
        $this->posponer($ejecucion, $errores[0]);
    }

    /**
     * @return array{nombre: string, contenido: string, periodo: string, resumen: array<string, mixed>}
     */
    protected function generarArchivo(ReporteProgramado $programado, EjecucionReporte $ejecucion): array
    {
        $filtros = FiltrosReporte::desdeDatos([
            ...array_filter($programado->filtros ?? [], fn (mixed $valor): bool => $valor !== null),
            'desde' => $ejecucion->periodo_desde->toDateString(),
            'hasta' => $ejecucion->periodo_hasta->toDateString(),
        ]);
        $reporte = ($this->generar)($filtros);
        $autor = "Envío programado «{$programado->nombre}» de {$programado->usuario->name}";

        $contenido = match ($programado->formato) {
            'pdf' => ($this->pdf)($reporte, $autor),
            'xlsx' => ($this->xlsx)($reporte, $autor),
            default => ($this->json)($reporte, $autor),
        };

        $desde = $ejecucion->periodo_desde->format('d/m/Y');
        $hasta = $ejecucion->periodo_hasta->format('d/m/Y');

        return [
            'nombre' => "reporte-ferroticket_{$filtros->desde->toDateString()}_{$filtros->hasta->toDateString()}.{$programado->formato}",
            'contenido' => $contenido,
            'periodo' => $desde === $hasta ? $desde : "{$desde} al {$hasta}",
            'resumen' => $reporte['resumen'],
        ];
    }

    protected function posponer(EjecucionReporte $ejecucion, string $error): void
    {
        $intentos = $ejecucion->intentos + 1;

        if ($intentos >= (int) config('ferrocarril.max_intentos_avisos')) {
            $this->cerrar($ejecucion, EjecucionReporte::FALLIDO, $error);

            return;
        }

        $ejecucion->update([
            'intentos' => $intentos,
            'error' => Str::limit($error, 497),
            'proximo_intento_en' => now()->addMinutes(min(2 ** $intentos, 360)),
        ]);
    }

    protected function cerrar(EjecucionReporte $ejecucion, string $estado, ?string $error = null): void
    {
        $ejecucion->update([
            'estado' => $estado,
            'intentos' => $ejecucion->intentos + 1,
            'error' => $error === null ? null : Str::limit($error, 497),
            'proximo_intento_en' => null,
            'terminada_en' => now(),
        ]);

        BitacoraAuditoria::registrarEvento(
            'Enviar',
            'ReporteProgramado',
            [
                'estado' => $estado,
                'periodo' => "{$ejecucion->periodo_desde->toDateString()} a {$ejecucion->periodo_hasta->toDateString()}",
                'destinatarios' => count($ejecucion->entregas),
                'huella' => $ejecucion->huella,
            ],
            $ejecucion->id_programado,
            $ejecucion->programado->id_usuario,
        );
    }
}
