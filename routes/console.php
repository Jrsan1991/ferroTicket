<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Los asientos retenidos o reservados sin pago vuelven solos a la venta.
Schedule::command('reservas:liberar-vencidas')->everyMinute()->withoutOverlapping();
Schedule::command('facturas:reintentar')->everyMinute()->withoutOverlapping();
Schedule::command('avisos:reintentar')->everyMinute()->withoutOverlapping();
// Los reportes programados que tocan y los que hay que reintentar (RF-08.3).
Schedule::command('reportes:enviar')->everyMinute()->withoutOverlapping();
// La cadena de la bitácora se revisa cada noche: si está rota, abre una alerta crítica.
Schedule::command('auditoria:verificar')->dailyAt('02:00')->timezone(config('ferrocarril.zona_horaria'));
