<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Cron\CronExpression;
use Database\Factories\ReporteProgramadoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Un reporte que se envía solo: cada cuánto, a quién, en qué formato y con qué filtros.
 *
 * @property int $id_programado
 * @property int $id_usuario
 * @property string $nombre
 * @property string $frecuencia
 * @property string $hora
 * @property int|null $dia_semana
 * @property int|null $dia_mes
 * @property string $expresion_cron
 * @property string $formato
 * @property list<string> $destinatarios
 * @property array<string, mixed>|null $filtros
 * @property bool $activo
 * @property CarbonInterface|null $proximo_envio_en
 * @property CarbonInterface|null $ultimo_envio_en
 */
#[Table('reportes_programados', key: 'id_programado')]
#[Fillable([
    'id_usuario',
    'nombre',
    'frecuencia',
    'hora',
    'dia_semana',
    'dia_mes',
    'expresion_cron',
    'formato',
    'destinatarios',
    'filtros',
    'activo',
    'proximo_envio_en',
    'ultimo_envio_en',
])]
class ReporteProgramado extends Model
{
    /** @use HasFactory<ReporteProgramadoFactory> */
    use HasFactory;

    public const FRECUENCIAS = ['diaria', 'semanal', 'mensual'];

    public const FORMATOS = ['pdf', 'xlsx', 'json'];

    /**
     * La expresión cron de una programación, en hora de Ecuador.
     */
    public static function expresion(string $frecuencia, string $hora, ?int $diaSemana, ?int $diaMes): string
    {
        [$horas, $minutos] = array_map(intval(...), explode(':', $hora));

        return match ($frecuencia) {
            'semanal' => "{$minutos} {$horas} * * ".(($diaSemana ?? 1) % 7),
            'mensual' => "{$minutos} {$horas} ".($diaMes ?? 1).' * *',
            default => "{$minutos} {$horas} * * *",
        };
    }

    /**
     * La primera vez después del momento dado en que toca enviar.
     */
    public function siguienteEnvio(CarbonInterface $despuesDe): CarbonImmutable
    {
        $zona = config('ferrocarril.zona_horaria');
        $siguiente = (new CronExpression($this->expresion_cron))
            ->getNextRunDate($despuesDe->toDateTimeImmutable()->setTimezone(new \DateTimeZone($zona)), timeZone: $zona);

        return CarbonImmutable::instance($siguiente)->utc();
    }

    /**
     * Los días que cubre un envío hecho en ese momento, ya terminados.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function periodo(CarbonInterface $momento): array
    {
        $hoy = CarbonImmutable::instance($momento->toDateTimeImmutable())->setTimezone(config('ferrocarril.zona_horaria'))->startOfDay();

        return match ($this->frecuencia) {
            'semanal' => [$hoy->subDays(7), $hoy->subDay()],
            'mensual' => [$hoy->subMonthNoOverflow()->startOfMonth(), $hoy->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            default => [$hoy->subDay(), $hoy->subDay()],
        };
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    /**
     * @return HasMany<EjecucionReporte, $this>
     */
    public function ejecuciones(): HasMany
    {
        return $this->hasMany(EjecucionReporte::class, 'id_programado', 'id_programado');
    }

    /**
     * @return HasOne<EjecucionReporte, $this>
     */
    public function ultimaEjecucion(): HasOne
    {
        return $this->hasOne(EjecucionReporte::class, 'id_programado', 'id_programado')->latestOfMany('id_ejecucion');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dia_semana' => 'integer',
            'dia_mes' => 'integer',
            'destinatarios' => 'array',
            'filtros' => 'array',
            'activo' => 'boolean',
            'proximo_envio_en' => 'datetime',
            'ultimo_envio_en' => 'datetime',
        ];
    }
}
