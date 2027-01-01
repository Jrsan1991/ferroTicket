<?php

namespace App\Actions\Auditoria;

use App\Actions\Documentos\DocumentoPdf;
use App\Models\AlertaSeguridad;
use App\Models\BitacoraAuditoria;
use App\Models\ConsentimientoLopdp;
use Carbon\CarbonInterface;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;

/**
 * Plantilla oficial del informe forense en PDF (RF-09.4): encabezado institucional, resumen
 * ejecutivo, actividad, alertas, consentimientos, tabla de evidencias y verificación.
 *
 * @phpstan-import-type Informe from InformeForense
 */
class InformeForensePdf
{
    /**
     * Más evidencias que estas harían un PDF inmanejable: el CSV las lleva todas.
     */
    public const MAXIMO_EVIDENCIAS = 1500;

    private const IZQUIERDA = 40;

    private const ANCHO = 515;

    private const LIMITE = 780;

    private DocumentoPdf $pdf;

    private float $y = 0;

    /**
     * @param  Informe  $informe
     * @param  LazyCollection<int, BitacoraAuditoria>  $evidencias
     */
    public function __invoke(array $informe, FiltrosBitacora $filtros, LazyCollection $evidencias): string
    {
        $this->pdf = new DocumentoPdf;

        $this->portada($informe, $filtros);
        $this->resumen($informe);
        $this->alertas($informe['alertas']);
        $this->consentimientos($informe['consentimientos']);
        $huella = $this->evidencias($evidencias, $informe['resumen']['eventos']);
        $this->verificacion($informe, $huella);
        $this->pie($informe);

        return $this->pdf->salida();
    }

    /**
     * @param  Informe  $informe
     */
    private function portada(array $informe, FiltrosBitacora $filtros): void
    {
        $emisor = config('facturacion.emisor');

        $this->pdf->texto(self::IZQUIERDA, 50, $emisor['razon_social'], 14, true);
        $this->pdf->texto(self::IZQUIERDA, 65, "RUC: {$emisor['ruc']} - {$emisor['direccion']}", 9);
        $this->pdf->texto(self::IZQUIERDA, 90, $informe['titulo'], 13, true);
        $this->y = 110;

        $encabezado = [
            'Periodo' => "{$filtros->desde?->format('d/m/Y')} al {$filtros->hasta?->format('d/m/Y')}",
            ...array_filter([
                'Módulo' => $filtros->modulo,
                'Acción' => $filtros->accion,
                'Entidad' => $filtros->entidad === null ? null : trim($filtros->entidad.' '.($filtros->idEntidad === null ? '' : "#{$filtros->idEntidad}")),
                'Usuario' => $filtros->idUsuario === null ? null : "#{$filtros->idUsuario}",
                'Dirección IP' => $filtros->ip,
            ]),
            'Generado el' => $informe['generado_en']->format('d/m/Y H:i:s').' (hora de Ecuador)',
            'Generado por' => $informe['generado_por'],
        ];

        foreach ($encabezado as $etiqueta => $valor) {
            $this->dato($etiqueta, $valor);
        }

        $this->y += 10;
    }

    /**
     * @param  Informe  $informe
     */
    private function resumen(array $informe): void
    {
        $cadena = $informe['cadena'];
        $resumen = $informe['resumen'];

        $this->titulo('1. Resumen ejecutivo');

        $this->pdf->texto(
            self::IZQUIERDA,
            $this->y,
            $cadena['integra']
                ? "INTEGRIDAD VERIFICADA: la cadena de {$cadena['revisados']} registros está completa y sin cambios."
                : "INTEGRIDAD COMPROMETIDA en el registro #{$cadena['falla']['id_bitacora']}: {$cadena['falla']['motivo']}",
            9,
            true,
            $cadena['integra'] ? [22, 101, 52] : [153, 27, 27],
        );
        $this->y += 18;

        $indicadores = [
            'Eventos registrados' => $resumen['eventos'],
            'Usuarios involucrados' => $resumen['usuarios'],
            'Accesos fallidos' => $resumen['accesos_fallidos'],
            'Accesos denegados por permisos' => $resumen['accesos_denegados'],
            'Intentos de alterar la bitácora' => $resumen['intentos_de_alteracion'],
            'Alertas de seguridad (abiertas)' => "{$resumen['alertas']} ({$resumen['alertas_abiertas']})",
            'Consentimientos LOPDP registrados' => $resumen['consentimientos'],
            'Copias de datos personales entregadas' => $resumen['copias_de_datos'],
            'Cuentas dadas de baja' => $resumen['bajas_de_cuentas'],
        ];

        foreach ($indicadores as $etiqueta => $valor) {
            $this->dato($etiqueta, (string) $valor, 200);
        }

        $this->y += 8;
        $this->tabla(
            ['Módulo' => 400, 'Eventos' => 115],
            array_map(fn (string $modulo, int $total): array => [$modulo, (string) $total], array_keys($informe['por_modulo']), array_values($informe['por_modulo'])),
        );
    }

    /**
     * @param  list<AlertaSeguridad>  $alertas
     */
    private function alertas(array $alertas): void
    {
        $this->titulo('2. Alertas de seguridad');
        $this->tabla(
            ['Detectada' => 90, 'Severidad' => 60, 'Estado' => 70, 'Alerta' => 245, 'Veces' => 50],
            array_map(fn (AlertaSeguridad $alerta): array => [
                $this->fecha($alerta->detectada_en),
                $alerta->severidad,
                $alerta->estado,
                Str::limit($alerta->titulo, 48),
                (string) $alerta->ocurrencias,
            ], $alertas),
        );
    }

    /**
     * @param  list<ConsentimientoLopdp>  $consentimientos
     */
    private function consentimientos(array $consentimientos): void
    {
        $this->titulo('3. Consentimientos de tratamiento de datos (LOPDP)');
        $this->tabla(
            ['Aceptado' => 100, 'Titular' => 240, 'Versión' => 75, 'Dirección IP' => 100],
            array_map(fn (ConsentimientoLopdp $consentimiento): array => [
                $this->fecha($consentimiento->aceptado_en),
                Str::limit($consentimiento->usuario->name.' (#'.$consentimiento->id_usuario.')', 46),
                $consentimiento->version,
                $consentimiento->direccion_ip ?? '-',
            ], $consentimientos),
        );
    }

    /**
     * La tabla de evidencias. Devuelve la huella de los sellos de todas las del periodo,
     * también las que no caben impresas.
     *
     * @param  LazyCollection<int, BitacoraAuditoria>  $evidencias
     */
    private function evidencias(LazyCollection $evidencias, int $total): string
    {
        $this->titulo('4. Evidencias');

        if ($total > self::MAXIMO_EVIDENCIAS) {
            $this->pdf->texto(self::IZQUIERDA, $this->y, 'Se imprimen las primeras '.self::MAXIMO_EVIDENCIAS." de {$total}. El CSV las incluye todas.", 9);
            $this->y += 16;
        }

        $columnas = ['#' => 40, 'Fecha' => 88, 'Usuario' => 92, 'Acción' => 98, 'Entidad' => 92, 'Sello' => 105];
        $this->cabecera($columnas);
        $contexto = hash_init('sha256');
        $impresas = 0;

        foreach ($evidencias as $registro) {
            hash_update($contexto, $registro->hash);

            if ($impresas >= self::MAXIMO_EVIDENCIAS) {
                continue;
            }

            $this->fila($columnas, [
                (string) $registro->id_bitacora,
                $this->fecha($registro->created_at),
                Str::limit($registro->usuario === null ? ($registro->id_usuario === null ? 'Sistema' : "#{$registro->id_usuario}") : $registro->usuario->name, 17),
                Str::limit($registro->accion, 19),
                Str::limit($registro->entidad, 14).($registro->id_entidad === null ? '' : " #{$registro->id_entidad}"),
                substr($registro->hash, 0, 16),
            ]);
            $impresas++;
        }

        if ($impresas === 0) {
            $this->pdf->texto(self::IZQUIERDA + 4, $this->y, 'Sin eventos con estos filtros.', 9);
            $this->y += 14;
        }

        $this->y += 12;

        return hash_final($contexto);
    }

    /**
     * @param  Informe  $informe
     */
    private function verificacion(array $informe, string $huella): void
    {
        $this->titulo('5. Verificación');
        $this->dato('Último sello de la bitácora', $informe['cadena']['sello'], 140);
        $this->dato('Huella de las evidencias', $huella, 140);
        $this->y += 4;
        $this->pdf->texto(self::IZQUIERDA, $this->y, 'La huella SHA-256 de este archivo queda anotada en la bitácora. Se comprueba con:', 8);
        $this->pdf->texto(self::IZQUIERDA, $this->y + 11, 'php artisan auditoria:verificar --archivo=<ruta del archivo>', 8);
    }

    /**
     * @param  Informe  $informe
     */
    private function pie(array $informe): void
    {
        $emisor = config('facturacion.emisor');
        $momento = $informe['generado_en']->format('d/m/Y H:i');

        $this->pdf->enCadaPagina(function (int $pagina, int $total) use ($emisor, $momento): void {
            $this->pdf->rectangulo(self::IZQUIERDA, 800, self::ANCHO, 0.6, [180, 180, 180]);
            $this->pdf->texto(self::IZQUIERDA, 814, "{$emisor['nombre_comercial']} - Confidencial. Generado el {$momento}.", 8);
            $this->pdf->textoDerecha(self::IZQUIERDA + self::ANCHO, 814, "Página {$pagina} de {$total}", 8);
        });
    }

    private function titulo(string $texto): void
    {
        // Un título no puede quedar solo al pie de una página.
        $this->asegurar(70);
        $this->y += 6;
        $this->pdf->texto(self::IZQUIERDA, $this->y, $texto, 11, true);
        $this->y += 18;
    }

    private function dato(string $etiqueta, string $valor, int $sangria = 90): void
    {
        $this->asegurar(13);
        $this->pdf->texto(self::IZQUIERDA, $this->y, "{$etiqueta}:", 9, true);
        $this->pdf->texto(self::IZQUIERDA + $sangria, $this->y, $valor, strlen($valor) > 60 ? 8 : 9);
        $this->y += 13;
    }

    /**
     * @param  array<string, int>  $columnas  Título y ancho en puntos.
     * @param  list<list<string>>  $filas
     */
    private function tabla(array $columnas, array $filas): void
    {
        $this->cabecera($columnas);

        if ($filas === []) {
            $this->pdf->texto(self::IZQUIERDA + 4, $this->y, 'Sin registros en el periodo.', 9);
            $this->y += 20;

            return;
        }

        foreach ($filas as $fila) {
            $this->fila($columnas, $fila);
        }

        $this->y += 12;
    }

    /**
     * @param  array<string, int>  $columnas
     */
    private function cabecera(array $columnas): void
    {
        $this->asegurar(30);
        $this->pdf->rectangulo(self::IZQUIERDA, $this->y - 10, self::ANCHO, 15, [238, 238, 238]);
        $x = self::IZQUIERDA;

        foreach ($columnas as $titulo => $ancho) {
            $this->pdf->texto($x + 4, $this->y, (string) $titulo, 8, true);
            $x += $ancho;
        }

        $this->y += 16;
    }

    /**
     * @param  array<string, int>  $columnas
     * @param  list<string>  $celdas
     */
    private function fila(array $columnas, array $celdas): void
    {
        if ($this->y + 11 > self::LIMITE) {
            $this->pdf->nuevaPagina();
            $this->y = 55;
            $this->cabecera($columnas);
        }

        $x = self::IZQUIERDA;

        foreach (array_values($columnas) as $indice => $ancho) {
            $this->pdf->texto($x + 4, $this->y, $celdas[$indice], 8);
            $x += $ancho;
        }

        $this->y += 11;
    }

    private function asegurar(int $alto): void
    {
        if ($this->y + $alto > self::LIMITE) {
            $this->pdf->nuevaPagina();
            $this->y = 55;
        }
    }

    private function fecha(CarbonInterface $fecha): string
    {
        return $fecha->copy()->setTimezone(config('ferrocarril.zona_horaria'))->format('d/m/Y H:i');
    }
}
