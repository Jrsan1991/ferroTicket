<?php

use App\Actions\Reportes\VerificarReporteJson;
use App\Models\BitacoraAuditoria;
use App\Models\FacturaElectronica;
use App\Models\Pago;
use App\Models\Reembolso;
use App\Models\Rol;
use App\Models\Tarifa;
use App\Models\Usuario;
use App\Models\Viaje;
use Carbon\CarbonImmutable;
use Database\Factories\PasajeroFactory;
use Database\Seeders\RolSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->gestor = Usuario::factory()->conPermisos(['reportes.ver', 'reportes.exportar'])->create();
    // Periodo que cubre la venta de hoy y los viajes, que salen dentro de unos días.
    $this->periodo = [
        'desde' => now(config('ferrocarril.zona_horaria'))->subDays(2)->toDateString(),
        'hasta' => now(config('ferrocarril.zona_horaria'))->addDays(10)->toDateString(),
    ];
});

/**
 * Venta de taquilla por el mismo camino que usa el cajero.
 *
 * @param  array<int, array<string, mixed>>  $pasajeros
 */
function venderPasajeros(Viaje $viaje, array $pasajeros): void
{
    $cajero = Usuario::factory()->conPermisos(['ventas.registrar'])->create();

    test()->actingAs($cajero)->postJson(route('ventas.store'), [
        'id_viaje' => $viaje->id_viaje,
        'pasajeros' => $pasajeros,
        'metodo_pago' => 'Efectivo',
        'caja' => 'Caja 1',
    ])->assertCreated();
}

/**
 * @param  array<string, mixed>  $filtros
 * @return array<string, mixed>
 */
function verReporte(array $filtros = []): array
{
    return test()->actingAs(test()->gestor)
        ->getJson(route('reportes.index', [...test()->periodo, ...$filtros]))
        ->assertOk()
        ->json();
}

/**
 * @param  array<string, mixed>  $filtros
 */
function exportarReporte(string $formato, array $filtros = []): TestResponse
{
    return test()->actingAs(test()->gestor)
        ->get(route('reportes.exportar', ['formato' => $formato, ...test()->periodo, ...$filtros]))
        ->assertOk();
}

/**
 * Lee las partes de un ZIP sin la extensión zip, comprobando el índice y la suma de cada una.
 *
 * @return array<string, string>
 */
function partesZip(string $zip): array
{
    $fin = unpack('Vfirma/vdisco/vdiscoIndice/ventradas/vtotal/Vtamano/Vinicio', substr($zip, -22));
    expect($fin['firma'])->toBe(0x06054B50);

    $partes = [];
    $posicion = $fin['inicio'];

    for ($i = 0; $i < $fin['total']; $i++) {
        $entrada = unpack(
            'Vfirma/vhecho/vminima/vbanderas/vmetodo/vhora/vfecha/Vcrc/Vcomprimido/Vtamano/vnombre/vextra/vcomentario/vdisco/vinterno/Vexterno/Vlocal',
            substr($zip, $posicion, 46),
        );
        expect($entrada['firma'])->toBe(0x02014B50);
        $nombre = substr($zip, $posicion + 46, $entrada['nombre']);

        $local = unpack('Vfirma/vminima/vbanderas/vmetodo/vhora/vfecha/Vcrc/Vcomprimido/Vtamano/vnombre/vextra', substr($zip, $entrada['local'], 30));
        expect($local['firma'])->toBe(0x04034B50);
        $contenido = gzinflate(substr($zip, $entrada['local'] + 30 + $local['nombre'] + $local['extra'], $entrada['comprimido']));

        expect(crc32($contenido))->toBe($entrada['crc'])->and(strlen($contenido))->toBe($entrada['tamano']);
        $partes[$nombre] = $contenido;
        $posicion += 46 + $entrada['nombre'] + $entrada['extra'] + $entrada['comentario'];
    }

    return $partes;
}

/**
 * Las celdas de cada hoja del libro, por nombre de hoja.
 *
 * @return array<string, list<list<string>>>
 */
function hojasXlsx(string $xlsx): array
{
    $partes = partesZip($xlsx);
    $libro = simplexml_load_string($partes['xl/workbook.xml']);
    $hojas = [];
    $numero = 0;

    foreach ($libro->sheets->sheet as $hoja) {
        $numero++;
        $filas = [];

        foreach (simplexml_load_string($partes["xl/worksheets/sheet{$numero}.xml"])->sheetData->row as $fila) {
            $celdas = [];

            foreach ($fila->c as $celda) {
                $celdas[] = (string) ($celda['t'] === null ? $celda->v : $celda->is->t);
            }

            $filas[] = $celdas;
        }

        $hojas[(string) $hoja['name']] = $filas;
    }

    return $hojas;
}

describe('acceso', function () {
    it('pide iniciar sesión', function () {
        $this->get(route('reportes.index'))->assertRedirect(route('login'));
        $this->get(route('reportes.exportar', 'pdf'))->assertRedirect(route('login'));
    });

    it('niega los reportes a quien no tiene el permiso', function () {
        $sinPermiso = Usuario::factory()->conPermisos(['ventas.registrar'])->create();

        $this->actingAs($sinPermiso)->get(route('reportes.index'))->assertForbidden();
        $this->actingAs($sinPermiso)->get(route('reportes.exportar', 'json'))->assertForbidden();
    });

    it('separa ver de exportar', function () {
        $soloVer = Usuario::factory()->conPermisos(['reportes.ver'])->create();

        $this->actingAs($soloVer)->get(route('reportes.index'))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina->component('reportes/Index')->where('puedeExportar', false));
        $this->actingAs($soloVer)->get(route('reportes.exportar', 'json'))->assertForbidden();
    });

    it('da los reportes al gestor y al financiero que siembra el sistema', function (string $nombre) {
        $this->seed(RolSeeder::class);
        $usuario = Usuario::factory()->create(['id_rol' => Rol::where('nombre', $nombre)->firstOrFail()->id_rol]);

        expect($usuario->tienePermiso('reportes.ver'))->toBeTrue()
            ->and($usuario->tienePermiso('reportes.exportar'))->toBeTrue();
    })->with(['Gestor', 'Financiero']);

    it('rechaza filtros que no existen', function (array $filtros, string $campo) {
        $this->actingAs($this->gestor)
            ->getJson(route('reportes.index', $filtros))
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor($campo);
    })->with([
        'fecha mal escrita' => [['desde' => '31/12/2026'], 'desde'],
        'periodo al revés' => [['desde' => '2026-05-10', 'hasta' => '2026-05-01'], 'hasta'],
        'ruta inexistente' => [['id_ruta' => 999], 'id_ruta'],
        'tarifa inventada' => [['tarifa' => 'VIP'], 'tarifa'],
        'canal inventado' => [['canal' => 'Teléfono'], 'canal'],
        'agrupación inventada' => [['agrupar' => 'color'], 'agrupar'],
    ]);
});

describe('cifras contra las ventas', function () {
    it('suma las ventas web y de taquilla con su ocupación', function () {
        $viaje = viajeEnVenta(10);
        ordenPagada($viaje);
        venderPasajeros($viaje, [datosPasajero(), datosPasajero()]);

        $reporte = verReporte();

        expect($reporte['resumen'])->toMatchArray([
            'ordenes' => 2,
            'boletos' => 3,
            'ingresos_brutos' => '30.00',
            'devoluciones' => '0.00',
            'ingreso_neto' => '30.00',
            'ocupacion_porcentaje' => 30,
        ])
            ->and($reporte['ocupacion']['totales'])->toMatchArray(['viajes' => 1, 'capacidad' => 10, 'boletos' => 3])
            ->and($reporte['cuadre'])->toMatchArray([
                'ordenes_revisadas' => 2,
                'vendido' => '30.00',
                'cobrado' => '30.00',
                'facturado' => '30.00',
                'cuadra' => true,
                'diferencias' => [],
            ]);
    });

    it('filtra por canal, ruta y periodo', function () {
        $viaje = viajeEnVenta();
        ordenPagada(viajeEnVenta());
        venderPasajeros($viaje, [datosPasajero(), datosPasajero()]);

        expect(verReporte(['canal' => 'Web'])['resumen'])->toMatchArray(['ordenes' => 1, 'boletos' => 1, 'ingresos_brutos' => '10.00'])
            ->and(verReporte(['canal' => 'Taquilla'])['resumen'])->toMatchArray(['ordenes' => 1, 'boletos' => 2, 'ingresos_brutos' => '20.00'])
            ->and(verReporte(['canal' => 'Agencia'])['resumen'])->toMatchArray(['ordenes' => 0, 'ingresos_brutos' => '0.00'])
            ->and(verReporte(['id_ruta' => $viaje->id_ruta])['resumen']['ingresos_brutos'])->toBe('20.00')
            ->and(verReporte(['id_ruta' => $viaje->id_ruta])['ocupacion']['totales']['boletos'])->toBe(2)
            ->and(verReporte(['desde' => '2020-01-01', 'hasta' => '2020-01-31'])['resumen'])->toMatchArray(['ordenes' => 0, 'boletos' => 0]);
    });

    it('filtra y agrupa por categoría de pasajero', function () {
        $viaje = viajeEnVenta();
        Tarifa::factory()->for($viaje->ruta, 'ruta')->create(['tipo_pasajero' => 'Nino', 'precio' => 4]);
        venderPasajeros($viaje, [
            datosPasajero(),
            datosPasajero(['tipo_pasajero' => 'Nino', 'fecha_nacimiento' => now()->subYears(6)->toDateString()]),
        ]);

        $porTarifa = collect(verReporte(['agrupar' => 'tarifa'])['ventas']['filas'])->keyBy('etiqueta');

        expect($porTarifa['Adulto'])->toMatchArray(['boletos' => 1, 'ingresos_brutos' => '10.00'])
            ->and($porTarifa['Niño'])->toMatchArray(['boletos' => 1, 'ingresos_brutos' => '4.00'])
            ->and(verReporte(['tarifa' => 'Nino'])['resumen'])->toMatchArray(['ordenes' => 1, 'boletos' => 1, 'ingresos_brutos' => '4.00', 'ocupacion_porcentaje' => 10])
            // El cuadre revisa la orden completa, aunque el reporte muestre solo una categoría.
            ->and(verReporte(['tarifa' => 'Nino'])['cuadre'])->toMatchArray(['vendido' => '14.00', 'cuadra' => true]);
    });

    it('agrupa por canal, día y mes', function () {
        $this->travelTo(CarbonImmutable::parse('2026-03-15 10:00', 'America/Guayaquil'));
        venderPasajeros(viajeEnVenta(), [datosPasajero()]);
        $periodo = ['desde' => '2026-03-01', 'hasta' => '2026-03-31'];

        expect(verReporte([...$periodo, 'agrupar' => 'canal'])['ventas']['filas'][0])->toMatchArray(['etiqueta' => 'Taquilla', 'boletos' => 1])
            ->and(verReporte([...$periodo, 'agrupar' => 'dia'])['ventas']['filas'][0])->toMatchArray(['clave' => '2026-03-15', 'etiqueta' => '15/03/2026'])
            ->and(verReporte([...$periodo, 'agrupar' => 'mes'])['ventas']['filas'][0])->toMatchArray(['clave' => '2026-03', 'etiqueta' => 'Marzo 2026']);
    });

    it('cuenta cada venta en el día de Ecuador y no en el de UTC', function () {
        // Las 23:30 en Ecuador ya son el día siguiente en UTC.
        $this->travelTo(CarbonImmutable::parse('2026-03-15 23:30', 'America/Guayaquil'));
        venderPasajeros(viajeEnVenta(), [datosPasajero()]);

        expect(verReporte(['desde' => '2026-03-15', 'hasta' => '2026-03-15'])['resumen']['ordenes'])->toBe(1)
            ->and(verReporte(['desde' => '2026-03-16', 'hasta' => '2026-03-16'])['resumen']['ordenes'])->toBe(0);
    });

    it('reparte el IVA entre los boletos sin perder centavos', function () {
        config()->set('ferrocarril.porcentaje_iva', 15);
        $viaje = viajeEnVenta();
        Tarifa::query()->update(['precio' => 3.33]);
        venderPasajeros($viaje, [datosPasajero(), datosPasajero(), datosPasajero()]);

        $reporte = verReporte();

        // 9,99 de boletos y 1,50 de IVA.
        expect($reporte['resumen'])->toMatchArray(['ingresos_brutos' => '11.49', 'iva' => '1.50'])
            ->and(verReporte(['tarifa' => 'Adulto'])['resumen']['ingresos_brutos'])->toBe('11.49')
            ->and($reporte['cuadre']['cuadra'])->toBeTrue();
    });

    it('hace que las categorías sumen el total aunque el IVA no se divida exacto', function () {
        config()->set('ferrocarril.porcentaje_iva', 15);
        $viaje = viajeEnVenta();
        Tarifa::query()->update(['precio' => 3.33]);
        Tarifa::factory()->for($viaje->ruta, 'ruta')->create(['tipo_pasajero' => 'Nino', 'precio' => 1.67]);
        $nino = datosPasajero(['tipo_pasajero' => 'Nino', 'fecha_nacimiento' => now()->subYears(6)->toDateString()]);
        venderPasajeros($viaje, [datosPasajero(), $nino]);

        $reporte = verReporte(['agrupar' => 'tarifa']);
        $centavos = fn (array $filas): int => array_sum(array_map(fn (array $fila): int => (int) round($fila['ingresos_brutos'] * 100), $filas));

        // 5,00 de boletos y 0,75 de IVA, repartidos 3,83 y 1,92.
        expect($reporte['resumen'])->toMatchArray(['ingresos_brutos' => '5.75', 'iva' => '0.75', 'ordenes' => 1, 'boletos' => 2])
            ->and($centavos($reporte['ventas']['filas']))->toBe(575)
            ->and($reporte['ventas']['filas'])->sequence(
                fn ($fila) => $fila->toMatchArray(['etiqueta' => 'Adulto', 'ordenes' => 1, 'ingresos_brutos' => '3.83']),
                fn ($fila) => $fila->toMatchArray(['etiqueta' => 'Niño', 'ordenes' => 1, 'ingresos_brutos' => '1.92']),
            );
    });

    it('deja fuera las órdenes canceladas y los viajes sin convoy', function () {
        $viaje = viajeEnVenta();
        $reserva = ordenPagada($viaje);
        venderPasajeros($viaje, [datosPasajero()]);
        $reserva->cancelar('Cambio de planes');

        $reporte = verReporte();

        expect($reporte['resumen'])->toMatchArray(['ordenes' => 1, 'boletos' => 1, 'ingresos_brutos' => '10.00'])
            ->and($reporte['ocupacion']['totales']['boletos'])->toBe(1)
            // La cancelación ya dejó pedida su devolución, así que no es una diferencia.
            ->and($reporte['cuadre']['cuadra'])->toBeTrue();

        $viaje->update(['estado_viaje' => 'Suspendido']);

        expect(verReporte()['ocupacion']['totales'])->toMatchArray(['viajes' => 0, 'capacidad' => 0, 'boletos' => 0]);
    });

    it('descuenta las devoluciones ya procesadas', function () {
        $reserva = ordenPagada();
        [$reembolso] = Reembolso::solicitar($reserva, 'Cortesía', 4.00);

        expect(verReporte()['resumen'])->toMatchArray(['devoluciones' => '0.00', 'ingreso_neto' => '10.00']);

        $financiero = Usuario::factory()->conPermisos(['pagos.ver', 'pagos.reembolsar'])->create();
        $this->actingAs($financiero)->putJson(route('reembolsos.update', $reembolso), ['aprobar' => true])->assertOk();

        expect(verReporte()['resumen'])->toMatchArray(['ingresos_brutos' => '10.00', 'devoluciones' => '4.00', 'ingreso_neto' => '6.00'])
            ->and(verReporte()['cuadre'])->toMatchArray(['devuelto' => '4.00', 'cuadra' => true]);
    });

    it('cuenta la procedencia por la provincia de la cédula', function () {
        venderPasajeros(viajeEnVenta(), [
            datosPasajero(['identificacion' => '1710034065']),
            datosPasajero(['identificacion' => '1003170402']),
            datosPasajero(['identificacion' => 'AB1234567', 'tipo_documento' => 'Pasaporte']),
            datosPasajero(['identificacion' => PasajeroFactory::cedula()]),
        ]);

        $procedencia = collect(verReporte()['procedencia']['filas'])->pluck('boletos', 'procedencia');

        expect($procedencia->sum())->toBe(4)
            ->and($procedencia['Pichincha'])->toBeGreaterThanOrEqual(1)
            ->and($procedencia['Imbabura'])->toBeGreaterThanOrEqual(1)
            ->and($procedencia['Extranjero (pasaporte)'])->toBe(1);
    });
});

describe('cuadre', function () {
    it('señala un cobro que no coincide con su venta', function () {
        $reserva = ordenPagada();
        Pago::where('id_reserva', $reserva->id_reserva)->update(['monto' => 8]);

        $cuadre = verReporte()['cuadre'];

        expect($cuadre['cuadra'])->toBeFalse()
            ->and($cuadre['diferencias'])->toHaveCount(1)
            ->and($cuadre['diferencias'][0])->toMatchArray([
                'codigo_reserva' => $reserva->codigo_reserva,
                'motivo' => 'El cobro aprobado no coincide con la venta',
                'vendido' => '10.00',
                'cobrado' => '8.00',
            ]);
    });

    it('señala una venta sin factura', function () {
        $reserva = ordenPagada();
        FacturaElectronica::where('id_reserva', $reserva->id_reserva)->delete();

        expect(verReporte()['cuadre']['diferencias'][0]['motivo'])->toBe('La venta no tiene factura');
    });

    it('señala el dinero retenido de una orden cancelada', function () {
        $reserva = ordenPagada();
        $reserva->cancelar('Cambio de planes');
        Reembolso::query()->update(['estado' => Reembolso::RECHAZADO]);

        $cuadre = verReporte()['cuadre'];

        expect($cuadre['cuadra'])->toBeFalse()
            ->and($cuadre['diferencias'][0])->toMatchArray([
                'motivo' => 'Cobro de una orden cancelada sin devolución registrada',
                'cobrado' => '10.00',
            ]);
    });
});

describe('exportaciones', function () {
    beforeEach(function () {
        $this->viaje = viajeEnVenta(10);
        ordenPagada($this->viaje);
        venderPasajeros($this->viaje, [datosPasajero(), datosPasajero()]);
    });

    it('descarga un PDF con el encabezado, los filtros y los totales', function () {
        $respuesta = exportarReporte('pdf', ['canal' => 'Taquilla']);
        $pdf = $respuesta->getContent();
        // Así quedan las cadenas dentro del PDF: en Windows-1252 y con los paréntesis escapados.
        $texto = fn (string $valor): string => '('.strtr(mb_convert_encoding($valor, 'Windows-1252', 'UTF-8'), ['(' => '\\(', ')' => '\\)']).')';

        $respuesta->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload("reporte-ferroticket_{$this->periodo['desde']}_{$this->periodo['hasta']}.pdf");
        expect($pdf)->toStartWith('%PDF-')->toContain('%%EOF')
            ->toContain($texto(config('facturacion.emisor.razon_social')))
            ->toContain($texto('Reporte operativo y comercial'))
            ->toContain($texto('Fecha de corte:'))
            ->toContain($texto('Taquilla'))
            ->toContain($texto('20,00'))
            ->toContain($texto('Página 1 de 1'));
    });

    it('descarga una hoja XLSX íntegra con las mismas cifras', function () {
        $respuesta = exportarReporte('xlsx');
        $hojas = hojasXlsx($respuesta->getContent());

        $respuesta->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertDownload("reporte-ferroticket_{$this->periodo['desde']}_{$this->periodo['hasta']}.xlsx");

        expect(array_keys($hojas))->toBe(['Resumen', 'Ventas', 'Ocupación', 'Procedencia'])
            ->and($hojas['Resumen'])->toContain(['Ingresos brutos', '30'], ['Boletos vendidos', '3'], ['Ocupación', '0.3'])
            ->and($hojas['Ventas'])->toContain(['Total', '2', '3', '30', '0', '30'])
            ->and($hojas['Ocupación'])->toContain(['Total', '1', '10', '3', '0.3']);

        foreach ($hojas as $filas) {
            expect($filas)->toContain([config('facturacion.emisor.razon_social')], ['Canal de venta', 'Todos']);
        }
    });

    it('descarga un JSON documentado que coincide con la vista previa y pasa la verificación', function () {
        $previa = verReporte(['agrupar' => 'canal']);
        $respuesta = exportarReporte('json', ['agrupar' => 'canal']);
        $documento = $respuesta->json();

        $respuesta->assertDownload("reporte-ferroticket_{$this->periodo['desde']}_{$this->periodo['hasta']}.json");

        // Solo cambia el instante en que se tomó cada uno.
        expect(collect($documento['reporte'])->except('fecha_corte')->all())
            ->toEqual(collect($previa)->except('fecha_corte')->all())
            ->and($documento['version_esquema'])->toBe('1.0')
            ->and($documento['$schema'])->toEndWith('/esquemas/reporte-v1.schema.json')
            ->and($documento['integridad']['algoritmo'])->toBe('sha256')
            ->and(app(VerificarReporteJson::class)($respuesta->getContent()))->toBe([]);
    });

    it('detecta un JSON alterado o incompleto', function () {
        $original = exportarReporte('json')->getContent();
        $verificar = app(VerificarReporteJson::class);

        $alterado = json_decode($original);
        $alterado->reporte->ventas->totales->ingresos_brutos = '90.00';

        expect($verificar((string) json_encode($alterado)))
            ->toContain('La huella no coincide: el archivo fue modificado o está dañado.')
            ->toContain('Las filas de ventas no suman el total de ingresos_brutos.')
            ->toContain('El resumen y los totales de ventas difieren en ingresos_brutos.')
            ->and($verificar(substr($original, 0, -200)))->toBe(['El archivo no es un objeto JSON válido.'])
            ->and($verificar(str_replace('"moneda": "USD"', '"moneda": "EUR"', $original)))->toBe(['documento.reporte.moneda: debe ser "USD".']);
    });

    it('verifica un archivo desde la consola', function () {
        $archivo = tempnam(sys_get_temp_dir(), 'reporte');
        file_put_contents($archivo, exportarReporte('json')->getContent());

        $this->artisan('reportes:verificar', ['archivo' => $archivo])->assertSuccessful();
        file_put_contents($archivo, '{}');
        $this->artisan('reportes:verificar', ['archivo' => $archivo])->assertFailed();

        unlink($archivo);
    });

    it('deja cada exportación en la bitácora', function () {
        exportarReporte('xlsx', ['canal' => 'Web']);

        $registro = BitacoraAuditoria::where('entidad', 'Reporte')->sole();

        expect($registro->accion)->toBe('Exportar')
            ->and($registro->id_usuario)->toBe($this->gestor->id_usuario)
            ->and($registro->valores_nuevos)->toMatchArray(['formato' => 'xlsx', 'canal' => 'Web', 'desde' => $this->periodo['desde']]);
    });

    it('no admite otros formatos', function () {
        $this->actingAs($this->gestor)->get('/reportes/exportar/csv')->assertNotFound();
    });
});

describe('base de datos', function () {
    it('deja cambiar columnas de las tablas que consultan las vistas', function () {
        Schema::table('pasajeros', fn (Blueprint $tabla) => $tabla->string('nombre', 90)->change());

        expect(DB::table('reporte_ventas_boletos')->count())->toBe(0);
    });
});
