<?php

namespace App\Actions\Auditoria;

use App\Models\AlertaSeguridad;
use App\Models\BitacoraAuditoria;
use App\Models\ConsentimientoLopdp;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;

/**
 * Reúne lo que va en un informe forense y de cumplimiento LOPDP (RF-09.4): resumen
 * ejecutivo, evidencias, alertas, consentimientos y el estado de la cadena de integridad.
 *
 * @phpstan-import-type Verificacion from VerificarCadena
 *
 * @phpstan-type Informe array{
 *     titulo: string, generado_en: CarbonImmutable, generado_por: string, cadena: Verificacion,
 *     resumen: array<string, int>, por_modulo: array<string, int>, por_accion: array<string, int>,
 *     alertas: list<AlertaSeguridad>, consentimientos: list<ConsentimientoLopdp>
 * }
 */
class InformeForense
{
    public const TITULO = 'Informe de auditoría forense y cumplimiento LOPDP';

    public function __construct(protected VerificarCadena $verificar) {}

    /**
     * Las evidencias no van aquí: pueden ser muchas y cada formato las recorre a su modo.
     *
     * @return Informe
     */
    public function __invoke(FiltrosBitacora $filtros, string $generadoPor): array
    {
        $porModulo = $this->contar($filtros, 'modulo');
        $porAccion = $this->contar($filtros, 'accion');
        $periodo = [$filtros->desde?->utc(), $filtros->hasta?->utc()];

        $alertas = AlertaSeguridad::query()
            ->whereBetween('detectada_en', $periodo)
            ->orderBy('detectada_en')
            ->get();
        $consentimientos = ConsentimientoLopdp::query()
            ->with('usuario')
            ->whereBetween('aceptado_en', $periodo)
            ->orderBy('aceptado_en')
            ->get();

        return [
            'titulo' => self::TITULO,
            'generado_en' => CarbonImmutable::now(config('ferrocarril.zona_horaria')),
            'generado_por' => $generadoPor,
            'cadena' => ($this->verificar)(),
            'resumen' => [
                'eventos' => array_sum($porModulo),
                'usuarios' => $this->consulta($filtros)->whereNotNull('id_usuario')->distinct()->count('id_usuario'),
                'accesos_fallidos' => $porAccion['Acceso fallido'] ?? 0,
                'accesos_denegados' => $porAccion['Acceso denegado'] ?? 0,
                'intentos_de_alteracion' => $porAccion['Intento de alteración'] ?? 0,
                'alertas' => $alertas->count(),
                'alertas_abiertas' => $alertas->where('estado', '!=', AlertaSeguridad::RESUELTA)->count(),
                'consentimientos' => $consentimientos->count(),
                'copias_de_datos' => $this->consulta($filtros)->where('entidad', 'DatosPersonales')->count(),
                'bajas_de_cuentas' => $this->consulta($filtros)->where('entidad', 'Usuario')->where('accion', 'Desactivar')->count(),
            ],
            'por_modulo' => $porModulo,
            'por_accion' => $porAccion,
            'alertas' => array_values($alertas->all()),
            'consentimientos' => array_values($consentimientos->all()),
        ];
    }

    /**
     * Las evidencias del periodo, de la más antigua a la más reciente.
     *
     * @return LazyCollection<int, BitacoraAuditoria>
     */
    public function evidencias(FiltrosBitacora $filtros): LazyCollection
    {
        return $this->consulta($filtros)->with('usuario')->lazyById(1000, 'id_bitacora');
    }

    /**
     * @return Builder<BitacoraAuditoria>
     */
    protected function consulta(FiltrosBitacora $filtros): Builder
    {
        return $filtros->aplicar(BitacoraAuditoria::query());
    }

    /**
     * @return array<string, int>
     */
    protected function contar(FiltrosBitacora $filtros, string $columna): array
    {
        return $this->consulta($filtros)
            ->toBase()
            ->select("{$columna} as grupo")
            ->selectRaw('COUNT(*) AS total')
            ->groupBy($columna)
            ->orderByDesc('total')
            ->pluck('total', 'grupo')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();
    }
}
