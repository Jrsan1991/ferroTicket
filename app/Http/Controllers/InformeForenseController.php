<?php

namespace App\Http\Controllers;

use App\Actions\Auditoria\FiltrosBitacora;
use App\Actions\Auditoria\InformeForense;
use App\Actions\Auditoria\InformeForenseCsv;
use App\Actions\Auditoria\InformeForensePdf;
use App\Actions\Seguridad\DetectorAnomalias;
use App\Models\BitacoraAuditoria;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exporta el informe forense en PDF o sus trazas en CSV, tras verificar la cadena (RF-09.4).
 */
class InformeForenseController extends Controller
{
    private const TIPOS_DE_CONTENIDO = [
        'pdf' => 'application/pdf',
        'csv' => 'text/csv; charset=UTF-8',
    ];

    public function __invoke(
        Request $request,
        string $formato,
        InformeForense $informe,
        InformeForensePdf $pdf,
        InformeForenseCsv $csv,
        DetectorAnomalias $detector,
    ): Response {
        Gate::authorize('export', BitacoraAuditoria::class);

        $filtros = FiltrosBitacora::desdeDatos($request->validate(FiltrosBitacora::reglas()))->conPeriodoPorDefecto();
        $datos = $informe($filtros, (string) $request->user()->name);

        if ($datos['cadena']['falla'] !== null) {
            $detector->bitacoraAlterada(
                "La cadena de integridad se rompe en el registro #{$datos['cadena']['falla']['id_bitacora']}.",
                $datos['cadena']['falla']['id_bitacora'],
            );
        }

        $contenido = $formato === 'pdf'
            ? $pdf($datos, $filtros, $informe->evidencias($filtros))
            : $csv($datos, $informe->evidencias($filtros));

        // La huella permite comprobar después que un archivo es el que salió de aquí.
        BitacoraAuditoria::registrarEvento('Exportar', 'InformeForense', [
            'formato' => $formato,
            'huella' => hash('sha256', $contenido),
            ...$filtros->parametros(),
        ]);

        $nombre = "informe-forense_{$filtros->desde?->toDateString()}_{$filtros->hasta?->toDateString()}.{$formato}";

        return response($contenido, 200, [
            'Content-Type' => self::TIPOS_DE_CONTENIDO[$formato],
            'Content-Disposition' => "attachment; filename=\"{$nombre}\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
