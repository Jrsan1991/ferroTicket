<?php

namespace App\Models;

use App\Actions\Auditoria\RegistrarAcceso;
use Carbon\CarbonInterface;
use Database\Factories\IntentoAccesoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Registro de cada intento de acceso. De él se deriva el bloqueo temporal de las cuentas.
 *
 * El bloqueo se calcula por correo, exista o no la cuenta, para no revelar cuáles están registradas.
 *
 * @property int $id_intento
 * @property int|null $id_usuario
 * @property string $email
 * @property string|null $direccion_ip
 * @property string|null $user_agent
 * @property bool $exitoso
 * @property string|null $motivo
 * @property Carbon|null $bloqueado_hasta
 * @property Carbon $created_at
 */
#[Table('intentos_acceso', key: 'id_intento')]
#[Fillable(['id_usuario', 'email', 'direccion_ip', 'user_agent', 'exitoso', 'motivo', 'bloqueado_hasta'])]
class IntentoAcceso extends Model
{
    /** @use HasFactory<IntentoAccesoFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * Motivo de los intentos hechos durante un bloqueo, que se registran pero no lo prolongan.
     */
    public const MOTIVO_BLOQUEADA = 'Cuenta bloqueada';

    /**
     * Devuelve hasta cuándo está bloqueado el acceso con este correo, o null si puede intentarlo.
     */
    public static function bloqueadoHasta(string $email): ?CarbonInterface
    {
        $hasta = static::ultimoCorte($email)?->bloqueado_hasta;

        return $hasta?->isFuture() ? $hasta : null;
    }

    /**
     * Registra un intento fallido y bloquea el acceso al llegar al máximo de fallos consecutivos.
     *
     * @return CarbonInterface|null Hasta cuándo queda bloqueado, si lo está.
     */
    public static function registrarFallo(string $email, ?Usuario $usuario, Request $request, string $motivo): ?CarbonInterface
    {
        $hasta = static::bloqueadoHasta($email);
        $nuevoBloqueo = null;

        if ($hasta !== null) {
            $motivo = self::MOTIVO_BLOQUEADA;
        } elseif (static::fallosConsecutivos($email) + 1 >= (int) config('auth.bloqueo.intentos')) {
            $hasta = $nuevoBloqueo = now()->addMinutes((int) config('auth.bloqueo.minutos'));
        }

        static::registrar($email, $usuario, $request, false, $motivo, $nuevoBloqueo);

        return $hasta;
    }

    /**
     * Registra un acceso completo, lo que reinicia la cuenta de fallos y levanta cualquier bloqueo.
     */
    public static function registrarExito(Usuario $usuario, Request $request, ?string $motivo = null): void
    {
        static::registrar($usuario->email, $usuario, $request, true, $motivo);
    }

    /**
     * Cuenta los fallos desde el último acceso correcto o el último bloqueo.
     */
    public static function fallosConsecutivos(string $email): int
    {
        return static::where('email', Str::lower($email))
            ->where('id_intento', '>', static::ultimoCorte($email)->id_intento ?? 0)
            ->where('exitoso', false)
            ->where('motivo', '!=', self::MOTIVO_BLOQUEADA)
            ->count();
    }

    /**
     * Explica el bloqueo indicando cuánto falta para volver a intentarlo.
     */
    public static function mensajeBloqueo(CarbonInterface $hasta): string
    {
        $minutos = max(1, (int) ceil(now()->diffInSeconds($hasta) / 60));
        $unidad = $minutos === 1 ? 'minuto' : 'minutos';

        return "Cuenta bloqueada por demasiados intentos fallidos. Inténtalo de nuevo en {$minutos} {$unidad}.";
    }

    /**
     * Obtiene el último intento que reinició la cuenta: un acceso correcto o el que bloqueó.
     */
    protected static function ultimoCorte(string $email): ?self
    {
        return static::where('email', Str::lower($email))
            ->where(fn ($query) => $query->where('exitoso', true)->orWhereNotNull('bloqueado_hasta'))
            ->latest('id_intento')
            ->first();
    }

    /**
     * Guarda el intento con el origen de la petición.
     */
    protected static function registrar(
        string $email,
        ?Usuario $usuario,
        Request $request,
        bool $exitoso,
        ?string $motivo,
        ?CarbonInterface $bloqueadoHasta = null,
    ): void {
        $intento = static::create([
            'id_usuario' => $usuario?->id_usuario,
            'email' => Str::limit(Str::lower($email), 255, ''),
            'direccion_ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 255, ''),
            'exitoso' => $exitoso,
            'motivo' => $motivo,
            'bloqueado_hasta' => $bloqueadoHasta,
        ]);

        app(RegistrarAcceso::class)($intento);
    }

    /**
     * Obtiene los atributos que deben convertirse de tipo.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'exitoso' => 'boolean',
            'bloqueado_hasta' => 'datetime',
        ];
    }
}
