<?php

namespace App\Http\Controllers;

use App\Actions\Reportes\FiltrosReporte;
use App\Actions\Reportes\GenerarReporte;
use App\Actions\Reportes\ReporteJson;
use App\Actions\Reportes\ReportePdf;
use App\Actions\Reportes\ReporteXlsx;
use App\Http\Requests\ConsultarReporteRequest;
use App\Models\BitacoraAuditoria;
use App\Models\RutaFerroviaria;
use App\Models\Tarifa;
use App\Models\Venta;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reportes operativos y comerciales: vista previa con filtros y exportación a PDF, XLSX y JSON.
 */
class ReporteController extends Controller
{
    private const TIPOS_DE_CONTENIDO = [
        'pdf' => 'application/pdf',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'json' => 'application/json; charset=UTF-8',
    ];

    public function index(ConsultarReporteRequest $request, GenerarReporte $generar): JsonResponse|InertiaResponse
    {
        $filtros = FiltrosReporte::desdeDatos($request->validated());
        $reporte = $generar($filtros);

        if ($request->expectsJson()) {
            return response()->json($reporte);
        }

        return Inertia::render('reportes/Index', [
            'reporte' => $reporte,
            'parametros' => $filtros->parametros(),
            'opciones' => [
                'rutas' => RutaFerroviaria::query()->orderBy('nombre')->get(['id_ruta', 'nombre']),
                'tarifas' => array_map(
                    fn (string $tipo): array => ['valor' => $tipo, 'etiqueta' => Tarifa::etiquetaTipo($tipo)],
                    Tarifa::TIPOS_PASAJERO,
                ),
                'canales' => Venta::CANALES,
                'agrupaciones' => FiltrosReporte::AGRUPACIONES,
            ],
            'puedeExportar' => $request->user()->tienePermiso('reportes.exportar'),
        ]);
    }

    public function exportar(
        ConsultarReporteRequest $request,
        string $formato,
        GenerarReporte $generar,
        ReportePdf $pdf,
        ReporteXlsx $xlsx,
        ReporteJson $json,
    ): Response {
        $filtros = FiltrosReporte::desdeDatos($request->validated());
        $reporte = $generar($filtros);
        $autor = (string) $request->user()->name;

        $contenido = match ($formato) {
            'pdf' => $pdf($reporte, $autor),
            'xlsx' => $xlsx($reporte, $autor),
            default => $json($reporte, $autor),
        };

        BitacoraAuditoria::registrarEvento('Exportar', 'Reporte', ['formato' => $formato, ...$filtros->parametros()]);

        $nombre = "reporte-ferroticket_{$filtros->desde->toDateString()}_{$filtros->hasta->toDateString()}.{$formato}";

        return response($contenido, 200, [
            'Content-Type' => self::TIPOS_DE_CONTENIDO[$formato],
            'Content-Disposition' => "attachment; filename=\"{$nombre}\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
