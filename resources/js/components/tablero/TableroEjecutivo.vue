<script setup lang="ts">
import { router, usePoll } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import BarrasHorizontales from '@/components/tablero/BarrasHorizontales.vue';
import GraficoColumnas from '@/components/tablero/GraficoColumnas.vue';
import TablaDeGrafico from '@/components/tablero/TablaDeGrafico.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { formatearMoneda } from '@/lib/vigencia';
import { dashboard } from '@/routes';
import type { PeriodoTablero, Tablero } from '@/types';

const props = defineProps<{ tablero: Tablero }>();

const PERIODOS: { valor: PeriodoTablero; etiqueta: string }[] = [
    { valor: 'hoy', etiqueta: 'Hoy' },
    { valor: '7d', etiqueta: '7 días' },
    { valor: '30d', etiqueta: '30 días' },
    { valor: 'mes', etiqueta: 'Este mes' },
    { valor: 'anio', etiqueta: 'Este año' },
];

// Los abordajes y las ventas aparecen solos, sin recargar la página.
usePoll(30_000, { only: ['tablero'] });

const cambiando = ref(false);

// Un solo filtro: todas las cifras y gráficos se recalculan juntos.
function elegir(periodo: PeriodoTablero): void {
    router.get(
        dashboard.url({ query: { periodo } }),
        {},
        {
            only: ['tablero'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => (cambiando.value = true),
            onFinish: () => (cambiando.value = false),
        },
    );
}

const entero = new Intl.NumberFormat('es-EC');
const decimal = new Intl.NumberFormat('es-EC', { maximumFractionDigits: 2 });
const compacto = new Intl.NumberFormat('es-EC', {
    notation: 'compact',
    maximumFractionDigits: 1,
});

function moneda(valor: number): string {
    return formatearMoneda(String(valor));
}

function ejeMoneda(valor: number): string {
    return `$${valor >= 10_000 ? compacto.format(valor) : entero.format(valor)}`;
}

function plural(cantidad: number, uno: string, varios: string): string {
    return `${entero.format(cantidad)} ${cantidad === 1 ? uno : varios}`;
}

const actualizado = computed(() =>
    new Intl.DateTimeFormat('es-EC', { timeStyle: 'medium' }).format(
        new Date(props.tablero.actualizado_en),
    ),
);

const porMes = computed(() => props.tablero.periodo === 'anio');

const serie = computed(() =>
    props.tablero.serie.map((punto) => ({
        etiqueta: punto.etiqueta,
        valor: Number(punto.ingreso_neto),
        detalle: plural(punto.boletos, 'boleto', 'boletos'),
    })),
);

const porRuta = computed(() =>
    [...props.tablero.rutas]
        .sort((una, otra) => otra.boletos - una.boletos)
        .map((ruta) => ({
            etiqueta: ruta.etiqueta,
            valor: ruta.boletos,
            texto: entero.format(ruta.boletos),
            detalle: `${formatearMoneda(ruta.ingreso_neto)} de ingreso neto`,
        })),
);

const ocupacion = computed(() =>
    props.tablero.ocupacion.map((fila) => ({
        etiqueta: fila.ruta,
        valor: fila.porcentaje,
        texto: `${decimal.format(fila.porcentaje)} %`,
        detalle: `${entero.format(fila.boletos)} de ${plural(fila.capacidad, 'asiento', 'asientos')} en ${plural(fila.viajes, 'viaje', 'viajes')}`,
    })),
);

const porCanal = computed(() =>
    props.tablero.canales.map((canal) => ({
        etiqueta: canal.etiqueta,
        valor: Number(canal.ingreso_neto),
        texto: formatearMoneda(canal.ingreso_neto),
        detalle: plural(canal.boletos, 'boleto', 'boletos'),
    })),
);

const procedencia = computed(() =>
    props.tablero.procedencia.map((fila) => ({
        etiqueta: fila.procedencia,
        valor: fila.boletos,
        texto: entero.format(fila.boletos),
        detalle: `${decimal.format(fila.porcentaje)} % de los visitantes`,
    })),
);
</script>

<template>
    <section class="space-y-4" aria-label="Indicadores de ventas y demanda">
        <div
            class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between"
        >
            <div class="flex flex-wrap gap-1" role="group" aria-label="Periodo">
                <Button
                    v-for="periodo in PERIODOS"
                    :key="periodo.valor"
                    size="sm"
                    :variant="
                        tablero.periodo === periodo.valor
                            ? 'default'
                            : 'outline'
                    "
                    :aria-pressed="tablero.periodo === periodo.valor"
                    :data-test="`periodo-${periodo.valor}`"
                    @click="elegir(periodo.valor)"
                >
                    {{ periodo.etiqueta }}
                </Button>
            </div>
            <p class="text-xs text-muted-foreground">
                En vivo · actualizado a las {{ actualizado }}
            </p>
        </div>

        <!-- Mientras se recalcula se conserva lo anterior, atenuado. -->
        <div
            class="space-y-4 transition-opacity"
            :class="cambiando ? 'opacity-50' : ''"
        >
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                <Card class="py-4 sm:col-span-2">
                    <CardContent>
                        <p class="text-sm text-muted-foreground">
                            Ingreso neto
                        </p>
                        <p
                            class="mt-1 text-5xl font-semibold tracking-tight"
                            data-test="kpi-ingreso"
                        >
                            {{ formatearMoneda(tablero.kpis.ingreso_neto) }}
                        </p>
                        <p class="mt-2 text-xs text-muted-foreground">
                            Vendido
                            {{ formatearMoneda(tablero.kpis.ingresos_brutos) }}
                            menos
                            {{ formatearMoneda(tablero.kpis.devoluciones) }}
                            devueltos
                        </p>
                    </CardContent>
                </Card>
                <Card class="py-4">
                    <CardContent>
                        <p class="text-sm text-muted-foreground">
                            Boletos vendidos
                        </p>
                        <p
                            class="mt-1 text-3xl font-semibold"
                            data-test="kpi-boletos"
                        >
                            {{ entero.format(tablero.kpis.boletos) }}
                        </p>
                        <p class="mt-2 text-xs text-muted-foreground">
                            En
                            {{
                                plural(tablero.kpis.ordenes, 'orden', 'órdenes')
                            }}
                        </p>
                    </CardContent>
                </Card>
                <Card class="py-4">
                    <CardContent>
                        <p class="text-sm text-muted-foreground">Ocupación</p>
                        <p
                            class="mt-1 text-3xl font-semibold"
                            data-test="kpi-ocupacion"
                        >
                            {{
                                decimal.format(
                                    tablero.kpis.ocupacion_porcentaje,
                                )
                            }}
                            %
                        </p>
                        <p class="mt-2 text-xs text-muted-foreground">
                            De los viajes que salen en el periodo
                        </p>
                    </CardContent>
                </Card>
                <Card class="py-4">
                    <CardContent>
                        <p class="text-sm text-muted-foreground">
                            Pasajeros embarcados
                        </p>
                        <p
                            class="mt-1 text-3xl font-semibold"
                            data-test="kpi-abordados"
                        >
                            {{ entero.format(tablero.kpis.abordados) }}
                        </p>
                        <p class="mt-2 text-xs text-muted-foreground">
                            Leídos en el control de abordaje
                        </p>
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">
                        Ingreso neto por {{ porMes ? 'mes' : 'día' }}
                    </CardTitle>
                    <CardDescription
                        >Según la fecha de venta, en dólares.</CardDescription
                    >
                </CardHeader>
                <CardContent>
                    <GraficoColumnas
                        :puntos="serie"
                        :descripcion="`Ingreso neto por ${porMes ? 'mes' : 'día'}`"
                        :formato="moneda"
                        :formato-eje="ejeMoneda"
                    />
                    <TablaDeGrafico
                        :columnas="[
                            porMes ? 'Mes' : 'Día',
                            'Ingreso neto',
                            'Boletos',
                        ]"
                        :filas="
                            serie.map((punto, indice) => [
                                punto.etiqueta,
                                moneda(punto.valor),
                                tablero.serie[indice].boletos,
                            ])
                        "
                    />
                </CardContent>
            </Card>

            <div class="grid gap-4 lg:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base"
                            >Demanda por ruta</CardTitle
                        >
                        <CardDescription
                            >Boletos vendidos en el periodo.</CardDescription
                        >
                    </CardHeader>
                    <CardContent>
                        <BarrasHorizontales :filas="porRuta" />
                        <TablaDeGrafico
                            :columnas="['Ruta', 'Boletos', 'Ingreso neto']"
                            :filas="
                                tablero.rutas.map((ruta) => [
                                    ruta.etiqueta,
                                    ruta.boletos,
                                    formatearMoneda(ruta.ingreso_neto),
                                ])
                            "
                        />
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base"
                            >Ocupación por ruta</CardTitle
                        >
                        <CardDescription
                            >Viajes que salen en el periodo, sobre su
                            capacidad.</CardDescription
                        >
                    </CardHeader>
                    <CardContent>
                        <BarrasHorizontales :filas="ocupacion" :maximo="100" />
                        <TablaDeGrafico
                            :columnas="[
                                'Ruta',
                                'Viajes',
                                'Capacidad',
                                'Boletos',
                                'Ocupación',
                            ]"
                            :filas="
                                tablero.ocupacion.map((fila) => [
                                    fila.ruta,
                                    fila.viajes,
                                    fila.capacidad,
                                    fila.boletos,
                                    `${decimal.format(fila.porcentaje)} %`,
                                ])
                            "
                        />
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base"
                            >Ingreso por canal de venta</CardTitle
                        >
                        <CardDescription
                            >Ingreso neto del periodo.</CardDescription
                        >
                    </CardHeader>
                    <CardContent>
                        <BarrasHorizontales :filas="porCanal" />
                        <TablaDeGrafico
                            :columnas="['Canal', 'Ingreso neto', 'Boletos']"
                            :filas="
                                tablero.canales.map((canal) => [
                                    canal.etiqueta,
                                    formatearMoneda(canal.ingreso_neto),
                                    canal.boletos,
                                ])
                            "
                        />
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base"
                            >Procedencia de los visitantes</CardTitle
                        >
                        <CardDescription
                            >Provincia de la cédula o pasaporte; las ocho
                            principales.</CardDescription
                        >
                    </CardHeader>
                    <CardContent>
                        <BarrasHorizontales :filas="procedencia" />
                        <TablaDeGrafico
                            :columnas="['Procedencia', 'Boletos', 'Porcentaje']"
                            :filas="
                                tablero.procedencia.map((fila) => [
                                    fila.procedencia,
                                    fila.boletos,
                                    `${decimal.format(fila.porcentaje)} %`,
                                ])
                            "
                        />
                    </CardContent>
                </Card>
            </div>
        </div>
    </section>
</template>
