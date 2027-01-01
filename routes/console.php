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
