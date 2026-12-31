<?php

namespace App\Console\Commands;

use App\Actions\Facturacion\AutorizarFactura;
use App\Models\FacturaElectronica;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('facturas:reintentar')]
#[Description('Envía al SRI las facturas pendientes cuyo reintento ya toca')]
class ReintentarFacturas extends Command
{
    public function handle(AutorizarFactura $autorizarFactura): int
    {
        $facturas = FacturaElectronica::query()->porEnviar()->orderBy('id_factura')->limit(50)->get();

        $autorizadas = $facturas
            ->map(fn (FacturaElectronica $factura): FacturaElectronica => $autorizarFactura($factura))
            ->where('estado', FacturaElectronica::AUTORIZADA)
            ->count();

        $this->components->info("Facturas enviadas: {$facturas->count()}. Autorizadas: {$autorizadas}.");

        return self::SUCCESS;
    }
}
