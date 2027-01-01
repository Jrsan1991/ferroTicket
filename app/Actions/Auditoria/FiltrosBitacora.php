<?php

namespace App\Actions\Auditoria;

use App\Models\BitacoraAuditoria;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lo que acota una consulta de la bitácora (RF-09.2). Lo comparten el visor, su API y el
 * informe forense. Las fechas son días de Ecuador.
 */
final readonly class FiltrosBitacora
{
    public function __construct(
        public ?CarbonImmutable $desde = null,
        public ?CarbonImmutable $hasta = null,
        public ?int $idUsuario = null,
        public ?string $modulo = null,
        public ?string $accion = null,
        public ?string $entidad = null,
        public ?int $idEntidad = null,
        public ?string $ip = null,
    ) {}

    /**
     * @return array<string, list<string>>
     */
    public static function reglas(): array
    {
        return [
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'id_usuario' => ['nullable', 'integer'],
            'modulo' => ['nullable', 'string', 'max:30'],
            'accion' => ['nullable', 'string', 'max:60'],
            'entidad' => ['nullable', 'string', 'max:60'],
            'id_entidad' => ['nullable', 'integer'],
            'ip' => ['nullable', 'string', 'max:45'],
        ];
    }

    /**
     * @param  array<string, mixed>  $datos  Ya validados.
     */
    public static function desdeDatos(array $datos): self
    {
        $zona = config('ferrocarril.zona_horaria');

        return new self(
            isset($datos['desde']) ? CarbonImmutable::parse($datos['desde'], $zona)->startOfDay() : null,
            isset($datos['hasta']) ? CarbonImmutable::parse($datos['hasta'], $zona)->endOfDay() : null,
            isset($datos['id_usuario']) ? (int) $datos['id_usuario'] : null,
            $datos['modulo'] ?? null,
            $datos['accion'] ?? null,
            $datos['entidad'] ?? null,
            isset($datos['id_entidad']) ? (int) $datos['id_entidad'] : null,
            $datos['ip'] ?? null,
        );
    }

    /**
     * Sin fechas, un informe va del primer día del mes hasta hoy.
     */
    public function conPeriodoPorDefecto(): self
    {
        $hoy = CarbonImmutable::now(config('ferrocarril.zona_horaria'));
        $hasta = $this->hasta ?? $hoy->max($this->desde ?? $hoy)->endOfDay();

        return new self(
            $this->desde ?? $hasta->startOfMonth(),
            $hasta,
            $this->idUsuario,
            $this->modulo,
            $this->accion,
            $this->entidad,
            $this->idEntidad,
            $this->ip,
        );
    }

    /**
     * @param  Builder<BitacoraAuditoria>  $consulta
     * @return Builder<BitacoraAuditoria>
     */
    public function aplicar(Builder $consulta): Builder
    {
        return $consulta
            ->when($this->desde, fn (Builder $q, CarbonImmutable $desde) => $q->where('created_at', '>=', $desde->utc()))
            ->when($this->hasta, fn (Builder $q, CarbonImmutable $hasta) => $q->where('created_at', '<=', $hasta->utc()))
            ->when($this->idUsuario, fn (Builder $q, int $usuario) => $q->where('id_usuario', $usuario))
            ->when($this->modulo, fn (Builder $q, string $modulo) => $q->where('modulo', $modulo))
            ->when($this->accion, fn (Builder $q, string $accion) => $q->where('accion', $accion))
            ->when($this->entidad, fn (Builder $q, string $entidad) => $q->where('entidad', $entidad))
            ->when($this->idEntidad !== null, fn (Builder $q) => $q->where('id_entidad', $this->idEntidad))
            ->when($this->ip, fn (Builder $q, string $ip) => $q->where('direccion_ip', $ip));
    }

    /**
     * Los filtros aplicados como parámetros de consulta.
     *
     * @return array<string, string|int>
     */
    public function parametros(): array
    {
        return array_filter([
            'desde' => $this->desde?->toDateString(),
            'hasta' => $this->hasta?->toDateString(),
            'id_usuario' => $this->idUsuario,
            'modulo' => $this->modulo,
            'accion' => $this->accion,
            'entidad' => $this->entidad,
            'id_entidad' => $this->idEntidad,
            'ip' => $this->ip,
        ], fn (mixed $valor): bool => $valor !== null);
    }
}
