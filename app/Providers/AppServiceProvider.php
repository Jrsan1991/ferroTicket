<?php

namespace App\Providers;

use App\Actions\Facturacion\ServicioSri;
use App\Actions\Facturacion\SriSimulado;
use App\Actions\Pagos\Pasarela;
use App\Actions\Pagos\PasarelaSimulada;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Foundation\DevCommands;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Registra cualquier servicio de la aplicación.
     */
    public function register(): void
    {
        $this->respetarModoDeTransaccionSqlite();

        // Entornos de prueba propios. Un conector real se registra aquí en su lugar.
        $this->app->bind(Pasarela::class, PasarelaSimulada::class);
        $this->app->bind(ServicioSri::class, SriSimulado::class);
    }

    /**
     * Inicializa cualquier servicio de la aplicación.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // "composer run dev" también ejecuta el programador, que libera los asientos vencidos.
        DevCommands::artisan('schedule:work', 'scheduler');
    }

    /**
     * Laravel solo aplica "transaction_mode" de SQLite desde PHP 8.4. Sin él, en PHP 8.3 dos
     * ventas simultáneas leen el inventario a la vez y la segunda falla con "database is
     * locked" en lugar de esperar su turno.
     */
    protected function respetarModoDeTransaccionSqlite(): void
    {
        if (PHP_VERSION_ID >= 80400) {
            return;
        }

        Connection::resolverFor('sqlite', fn ($pdo, string $database, string $prefix, array $config): SQLiteConnection => new class($pdo, $database, $prefix, $config) extends SQLiteConnection
        {
            protected function executeBeginTransactionStatement(): void
            {
                parent::executeBeginTransactionStatement();

                $modo = $this->getConfig('transaction_mode') ?? 'DEFERRED';

                if ($modo === 'DEFERRED') {
                    return;
                }

                // PDO ya marcó la transacción como abierta: se reabre con el modo pedido.
                $pdo = $this->getPdo();
                $pdo->exec('COMMIT');

                try {
                    $pdo->exec("BEGIN {$modo} TRANSACTION");
                } catch (Throwable $excepcion) {
                    // Deja a PDO sin transacción abierta antes de informar el fallo.
                    $pdo->exec('BEGIN');
                    $pdo->rollBack();

                    throw $excepcion;
                }
            }
        });
    }

    /**
     * Configura los comportamientos predeterminados para aplicaciones listas para producción.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
