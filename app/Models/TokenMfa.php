<?php

namespace App\Models;

use Database\Factories\TokenMfaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

/**
 * Código de un solo uso para el segundo factor de autenticación.
 *
 * @property int $id_token
 * @property int $id_usuario
 * @property string $codigo
 * @property Carbon $expira_en
 * @property Carbon|null $usado_en
 * @property int $intentos
 * @property string|null $direccion_ip
 * @property Carbon $created_at
 */
#[Table('tokens_mfa', key: 'id_token')]
#[Fillable(['id_usuario', 'codigo', 'expira_en', 'usado_en', 'intentos', 'direccion_ip'])]
#[Hidden(['codigo'])]
class TokenMfa extends Model
{
    /** @use HasFactory<TokenMfaFactory> */
    use HasFactory;

    /**
     * Intentos que admite cada código antes de quedar invalidado.
     */
    public const MAX_INTENTOS = 5;

    /**
     * Obtiene el usuario al que se envió el código.
     *
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    /**
     * Obtiene el último código emitido al usuario, que es el único que puede aceptarse.
     */
    public static function ultimoDe(Usuario $usuario): ?self
    {
        return static::where('id_usuario', $usuario->id_usuario)->latest('id_token')->first();
    }

    /**
     * Invalida los códigos pendientes del usuario y crea uno nuevo.
     *
     * @return array{0: self, 1: string} El registro y el código en claro para enviarlo.
     */
    public static function emitirPara(Usuario $usuario, ?string $ip): array
    {
        static::where('id_usuario', $usuario->id_usuario)
            ->whereNull('usado_en')
            ->where('expira_en', '>', now())
            ->update(['expira_en' => now()]);

        $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $token = static::create([
            'id_usuario' => $usuario->id_usuario,
            'codigo' => Hash::make($codigo),
            'expira_en' => now()->addMinutes((int) config('auth.mfa.expira_minutos')),
            'direccion_ip' => $ip,
        ]);

        return [$token, $codigo];
    }

    /**
     * Explica por qué el código ya no puede usarse, o devuelve null si sigue vigente.
     */
    public function motivoRechazo(): ?string
    {
        return match (true) {
            $this->usado_en !== null => 'Ese código ya fue utilizado. Solicita uno nuevo.',
            $this->expira_en->isPast() => 'El código venció. Solicita uno nuevo.',
            $this->intentos >= self::MAX_INTENTOS => 'Demasiados intentos con este código. Solicita uno nuevo.',
            default => null,
        };
    }

    /**
     * Comprueba el código y, si es correcto, lo marca como usado para que no pueda repetirse.
     */
    public function consumir(string $codigo): bool
    {
        if (! Hash::check($codigo, $this->codigo)) {
            $this->increment('intentos');

            return false;
        }

        // La condición sobre usado_en evita que dos peticiones simultáneas lo aprovechen.
        return static::whereKey($this->getKey())->whereNull('usado_en')->update(['usado_en' => now()]) === 1;
    }

    /**
     * Obtiene los atributos que deben convertirse de tipo.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expira_en' => 'datetime',
            'usado_en' => 'datetime',
            'intentos' => 'integer',
        ];
    }
}
