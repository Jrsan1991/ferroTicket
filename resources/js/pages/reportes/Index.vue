<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { CalendarClock, Download } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { formatearMoneda } from '@/lib/vigencia';
import { exportar, index as reportes } from '@/routes/reportes';
import { index as programados } from '@/routes/reportes/programados';

type Cifras = {
    ordenes: number;
    boletos: number;
    ingresos_brutos: string;
    devoluciones: string;
    ingreso_neto: string;
};

type Ocupacion = {
    viajes: number;
    capacidad: number;
    boletos: number;
    porcentaje: number;
};

type Props = {
    reporte: {
        fecha_corte: string;
        zona_horaria: string;
        filtros: { desde: string; hasta: string; agrupar: string };
        resumen: Cifras & {
            iva: string;
            boletos_anulados: number;
            ocupacion_porcentaje: number;
        };
        ventas: {
            filas: (Cifras & { clave: string; etiqueta: string })[];
            totales: Cifras;
        };
        ocupacion: {
            filas: (Ocupacion & { id_ruta: number; ruta: string })[];
            totales: Ocupacion;
        };
        procedencia: {
            filas: {
                procedencia: string;
                boletos: number;
                porcentaje: number;
            }[];
        };
        cuadre: {
            ordenes_revisadas: number;
            vendido: string;
            cobrado: string;
            facturado: string;
            devuelto: string;
            anticipos: string;
            cuadra: boolean;
            diferencias: {
                codigo_reserva: string;
                motivo: string;
                vendido: string;
                cobrado: string;
                facturado: string | null;
            }[];
        };
    };
    parametros: {
        desde: string;
        hasta: string;
        id_ruta?: number;
        tarifa?: string;
        canal?: string;
        agrupar: string;
    };
    opciones: {
        rutas: { id_ruta: number; nombre: string }[];
        tarifas: { valor: string; etiqueta: string }[];
        canales: string[];
        agrupaciones: Record<string, string>;
    };
    puedeExportar: boolean;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Reportes', href: reportes() }],
    },
});

const TODOS = 'TODOS';

const PERIODOS = {
    hoy: 'Hoy',
    semana: 'Últimos 7 días',
    mes: 'Este mes',
    mes_anterior: 'Mes anterior',
    anio: 'Este año',
    otro: 'Personalizado',
};

type Periodo = keyof typeof PERIODOS;

function desdeParametros(parametros: Props['parametros']) {
    return {
        desde: parametros.desde,
        hasta: parametros.hasta,
        id_ruta: parametros.id_ruta ? String(parametros.id_ruta) : TODOS,
        tarifa: parametros.tarifa ?? TODOS,
        canal: parametros.canal ?? TODOS,
        agrupar: parametros.agrupar,
    };
}

const filtro = reactive(desdeParametros(props.parametros));

// El servidor completa los filtros que falten: el formulario muestra los aplicados.
watch(
    () => props.parametros,
    (parametros) => Object.assign(filtro, desdeParametros(parametros)),
);

// Fechas de un periodo frecuente, contadas desde el día actual en Ecuador.
function rango(periodo: Periodo): [string, string] | null {
    const hoy = new Intl.DateTimeFormat('en-CA', {
        timeZone: props.reporte.zona_horaria,
    }).format(new Date());
    const [anio, mes, dia] = hoy.split('-').map(Number);
    const fecha = (a: number, m: number, d: number) =>
        new Date(Date.UTC(a, m, d)).toISOString().slice(0, 10);

    switch (periodo) {
        case 'hoy':
            return [hoy, hoy];
        case 'semana':
            return [fecha(anio, mes - 1, dia - 6), hoy];
        case 'mes':
            return [fecha(anio, mes - 1, 1), hoy];
        case 'mes_anterior':
            return [fecha(anio, mes - 2, 1), fecha(anio, mes - 1, 0)];
        case 'anio':
            return [fecha(anio, 0, 1), hoy];
        default:
            return null;
    }
}

const periodo = computed<Periodo>({
    get: () =>
        (Object.keys(PERIODOS) as Periodo[]).find((opcion) => {
            const fechas = rango(opcion);

            return fechas?.[0] === filtro.desde && fechas[1] === filtro.hasta;
        }) ?? 'otro',
    set: (opcion) => {
        const fechas = rango(opcion);

        if (fechas) {
            [filtro.desde, filtro.hasta] = fechas;
        }
    },
});

const page = usePage();
const generando = ref(false);

function visitar(datos: Record<string, string>): void {
    router.get(reportes.url(), datos, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onStart: () => (generando.value = true),
        onFinish: () => (generando.value = false),
    });
}

function generar(): void {
    visitar(
        Object.fromEntries(
            Object.entries(filtro).filter(
                ([, valor]) => valor !== '' && valor !== TODOS,
            ),
        ),
    );
}

// Los archivos salen de los filtros aplicados, no de los que se estén editando.
const hayCambios = computed(() => {
    const aplicados = desdeParametros(props.parametros);

    return (Object.keys(aplicados) as (keyof typeof aplicados)[]).some(
        (campo) => aplicados[campo] !== filtro[campo],
    );
});

const indicadores = computed(() => {
    const resumen = props.reporte.resumen;

    return [
        { titulo: 'Órdenes', valor: entero(resumen.ordenes), nota: null },
        {
            titulo: 'Boletos',
            valor: entero(resumen.boletos),
            nota: resumen.boletos_anulados
                ? `${entero(resumen.boletos_anulados)} anulados después de la venta`
                : null,
        },
        {
            titulo: 'Ingresos brutos',
            valor: formatearMoneda(resumen.ingresos_brutos),
            nota:
                Number(resumen.iva) > 0
                    ? `Incluye ${formatearMoneda(resumen.iva)} de IVA`
                    : null,
        },
        {
            titulo: 'Devoluciones',
            valor: formatearMoneda(resumen.devoluciones),
            nota: null,
        },
        {
            titulo: 'Ingreso neto',
            valor: formatearMoneda(resumen.ingreso_neto),
            nota: null,
        },
        {
            titulo: 'Ocupación',
            valor: porcentaje(resumen.ocupacion_porcentaje),
            nota: 'De los viajes que salen en el periodo',
        },
    ];
});

function entero(valor: number): string {
    return new Intl.NumberFormat('es-EC').format(valor);
}

function porcentaje(valor: number): string {
    return `${new Intl.NumberFormat('es-EC', { maximumFractionDigits: 2 }).format(valor)} %`;
}

function fecha(valor: string): string {
    return valor.split('-').reverse().join('/');
}

const corte = computed(() =>
    new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'short',
        timeStyle: 'short',
        timeZone: props.reporte.zona_horaria,
    }).format(new Date(props.reporte.fecha_corte)),
);
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
        <Head title="Reportes" />

        <div
            class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start"
        >
            <Heading
                title="Reportes"
                description="Ventas, ingresos, ocupación por ruta y procedencia de los visitantes."
            />
            <Button v-if="puedeExportar" variant="outline" size="sm" as-child>
                <Link :href="programados()" data-test="envios-programados">
                    <CalendarClock class="size-4" />
                    Envíos programados
                </Link>
            </Button>
        </div>

        <form
            class="grid gap-3 sm:grid-cols-3 lg:grid-cols-4"
            @submit.prevent="generar"
        >
            <div class="grid content-start gap-1.5">
                <Label for="filtro-periodo">Periodo</Label>
                <Select v-model="periodo">
                    <SelectTrigger id="filtro-periodo" class="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="(nombre, clave) in PERIODOS"
                            :key="clave"
                            :value="clave"
                        >
                            {{ nombre }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div class="grid content-start gap-1.5">
                <Label for="filtro-desde">Desde</Label>
                <Input id="filtro-desde" v-model="filtro.desde" type="date" />
                <InputError :message="page.props.errors.desde" />
            </div>
            <div class="grid content-start gap-1.5">
                <Label for="filtro-hasta">Hasta</Label>
                <Input id="filtro-hasta" v-model="filtro.hasta" type="date" />
                <InputError :message="page.props.errors.hasta" />
            </div>
            <div class="grid content-start gap-1.5">
                <Label for="filtro-ruta">Ruta</Label>
                <Select v-model="filtro.id_ruta">
                    <SelectTrigger id="filtro-ruta" class="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="TODOS">Todas</SelectItem>
                        <SelectItem
                            v-for="ruta in opciones.rutas"
                            :key="ruta.id_ruta"
                            :value="String(ruta.id_ruta)"
                        >
                            {{ ruta.nombre }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div class="grid content-start gap-1.5">
                <Label for="filtro-tarifa">Tarifa</Label>
                <Select v-model="filtro.tarifa">
                    <SelectTrigger id="filtro-tarifa" class="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="TODOS">Todas</SelectItem>
                        <SelectItem
                            v-for="tarifa in opciones.tarifas"
                            :key="tarifa.valor"
                            :value="tarifa.valor"
                        >
                            {{ tarifa.etiqueta }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div class="grid content-start gap-1.5">
                <Label for="filtro-canal">Canal de venta</Label>
                <Select v-model="filtro.canal">
                    <SelectTrigger id="filtro-canal" class="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="TODOS">Todos</SelectItem>
                        <SelectItem
                            v-for="canal in opciones.canales"
                            :key="canal"
                            :value="canal"
                        >
                            {{ canal }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div class="grid content-start gap-1.5">
                <Label for="filtro-agrupar">Agrupar por</Label>
                <Select v-model="filtro.agrupar">
                    <SelectTrigger id="filtro-agrupar" class="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="(nombre, clave) in opciones.agrupaciones"
                            :key="clave"
                            :value="String(clave)"
                        >
                            {{ nombre }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div class="flex items-start gap-2 pt-5">
                <Button
                    type="submit"
                    :disabled="generando"
                    data-test="generar-reporte"
                >
                    <Spinner v-if="generando" />
                    Generar
                </Button>
                <Button type="button" variant="ghost" @click="visitar({})">
                    Limpiar
                </Button>
            </div>
        </form>

        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <p class="text-sm text-muted-foreground">
                Del {{ fecha(reporte.filtros.desde) }} al
                {{ fecha(reporte.filtros.hasta) }} · datos al {{ corte }}
            </p>
            <div v-if="puedeExportar" class="flex flex-col gap-1 sm:items-end">
                <div class="flex gap-2">
                    <Button
                        v-for="formato in ['pdf', 'xlsx', 'json']"
                        :key="formato"
                        variant="outline"
                        size="sm"
                        as-child
                    >
                        <a
                            :href="exportar.url(formato, { query: parametros })"
                            :data-test="`exportar-${formato}`"
                            download
                        >
                            <Download />
                            {{ formato.toUpperCase() }}
                        </a>
                    </Button>
                </div>
                <span v-if="hayCambios" class="text-xs text-muted-foreground">
                    Genera de nuevo para exportar con los filtros nuevos.
                </span>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
            <Card
                v-for="indicador in indicadores"
                :key="indicador.titulo"
                class="gap-2 py-4"
            >
                <CardHeader>
                    <CardDescription>{{ indicador.titulo }}</CardDescription>
                </CardHeader>
                <CardContent>
                    <p class="text-2xl font-semibold">{{ indicador.valor }}</p>
                    <p
                        v-if="indicador.nota"
                        class="text-xs text-muted-foreground"
                    >
                        {{ indicador.nota }}
                    </p>
                </CardContent>
            </Card>
        </div>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">
                    Ventas por
                    {{
                        opciones.agrupaciones[
                            reporte.filtros.agrupar
                        ]?.toLowerCase()
                    }}
                </CardTitle>
                <CardDescription>
                    Según la fecha de la venta. No incluye órdenes canceladas.
                    <template v-if="reporte.filtros.agrupar === 'tarifa'">
                        Una orden con varias categorías cuenta en cada una.
                    </template>
                </CardDescription>
            </CardHeader>
            <CardContent class="overflow-x-auto p-0">
                <p
                    v-if="reporte.ventas.filas.length === 0"
                    class="px-6 pb-4 text-sm text-muted-foreground"
                >
                    No hay ventas con estos filtros.
                </p>
                <table v-else class="w-full text-left text-sm">
                    <thead
                        class="border-y bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="px-4 py-3">
                                {{
                                    opciones.agrupaciones[
                                        reporte.filtros.agrupar
                                    ]
                                }}
                            </th>
                            <th class="px-4 py-3 text-right">Órdenes</th>
                            <th class="px-4 py-3 text-right">Boletos</th>
                            <th class="px-4 py-3 text-right">Brutos</th>
                            <th class="px-4 py-3 text-right">Devuelto</th>
                            <th class="px-4 py-3 text-right">Neto</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y tabular-nums">
                        <tr
                            v-for="fila in reporte.ventas.filas"
                            :key="fila.clave"
                        >
                            <td class="px-4 py-3">{{ fila.etiqueta }}</td>
                            <td class="px-4 py-3 text-right">
                                {{ entero(fila.ordenes) }}
                            </td>
                            <td class="px-4 py-3 text-right">
                                {{ entero(fila.boletos) }}
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                {{ formatearMoneda(fila.ingresos_brutos) }}
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                {{ formatearMoneda(fila.devoluciones) }}
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                {{ formatearMoneda(fila.ingreso_neto) }}
                            </td>
                        </tr>
                    </tbody>
                    <tfoot class="border-t-2 font-semibold tabular-nums">
                        <tr data-test="totales-ventas">
                            <td class="px-4 py-3">Total</td>
                            <td class="px-4 py-3 text-right">
                                {{ entero(reporte.ventas.totales.ordenes) }}
                            </td>
                            <td class="px-4 py-3 text-right">
                                {{ entero(reporte.ventas.totales.boletos) }}
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                {{
                                    formatearMoneda(
                                        reporte.ventas.totales.ingresos_brutos,
                                    )
                                }}
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                {{
                                    formatearMoneda(
                                        reporte.ventas.totales.devoluciones,
                                    )
                                }}
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                {{
                                    formatearMoneda(
                                        reporte.ventas.totales.ingreso_neto,
                                    )
                                }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </CardContent>
        </Card>

        <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-2">
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">Ocupación por ruta</CardTitle>
                    <CardDescription>
                        Viajes que salen en el periodo, sin los cancelados ni
                        suspendidos.
                    </CardDescription>
                </CardHeader>
                <CardContent class="overflow-x-auto p-0">
                    <p
                        v-if="reporte.ocupacion.filas.length === 0"
                        class="px-6 pb-4 text-sm text-muted-foreground"
                    >
                        No hay viajes en este periodo.
                    </p>
                    <table v-else class="w-full text-left text-sm">
                        <thead
                            class="border-y bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="px-4 py-3">Ruta</th>
                                <th class="px-4 py-3 text-right">Viajes</th>
                                <th class="px-4 py-3 text-right">Capacidad</th>
                                <th class="px-4 py-3 text-right">Boletos</th>
                                <th class="px-4 py-3 text-right">Ocupación</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y tabular-nums">
                            <tr
                                v-for="fila in reporte.ocupacion.filas"
                                :key="fila.id_ruta"
                            >
                                <td class="px-4 py-3">{{ fila.ruta }}</td>
                                <td class="px-4 py-3 text-right">
                                    {{ entero(fila.viajes) }}
                                </td>
                                <td class="px-4 py-3 text-right">
                                    {{ entero(fila.capacidad) }}
                                </td>
                                <td class="px-4 py-3 text-right">
                                    {{ entero(fila.boletos) }}
                                </td>
                                <td
                                    class="px-4 py-3 text-right whitespace-nowrap"
                                >
                                    {{ porcentaje(fila.porcentaje) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">
                        Procedencia de los visitantes
                    </CardTitle>
                    <CardDescription>
                        Provincia que emitió la cédula, o extranjero si se usó
                        pasaporte.
                    </CardDescription>
                </CardHeader>
                <CardContent class="overflow-x-auto p-0">
                    <p
                        v-if="reporte.procedencia.filas.length === 0"
                        class="px-6 pb-4 text-sm text-muted-foreground"
                    >
                        No hay boletos con estos filtros.
                    </p>
                    <table v-else class="w-full text-left text-sm">
                        <thead
                            class="border-y bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="px-4 py-3">Procedencia</th>
                                <th class="px-4 py-3 text-right">Boletos</th>
                                <th class="px-4 py-3 text-right">Porcentaje</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y tabular-nums">
                            <tr
                                v-for="fila in reporte.procedencia.filas"
                                :key="fila.procedencia"
                            >
                                <td class="px-4 py-3">
                                    {{ fila.procedencia }}
                                </td>
                                <td class="px-4 py-3 text-right">
                                    {{ entero(fila.boletos) }}
                                </td>
                                <td
                                    class="px-4 py-3 text-right whitespace-nowrap"
                                >
                                    {{ porcentaje(fila.porcentaje) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </CardContent>
            </Card>
        </div>

        <Card>
            <CardHeader>
                <CardTitle class="flex items-center gap-2 text-base">
                    Cuadre con los registros financieros
                    <Badge
                        variant="outline"
                        data-test="resultado-cuadre"
                        :class="
                            reporte.cuadre.cuadra
                                ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300'
                                : 'border-red-200 bg-red-50 text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300'
                        "
                    >
                        {{
                            reporte.cuadre.cuadra
                                ? 'Sin diferencias'
                                : `${reporte.cuadre.diferencias.length} por revisar`
                        }}
                    </Badge>
                </CardTitle>
                <CardDescription>
                    Cada venta se compara, por la orden completa, con lo cobrado
                    y facturado. También se buscan cobros sin una venta que los
                    respalde.
                </CardDescription>
            </CardHeader>
            <CardContent class="space-y-4 p-0">
                <dl class="grid gap-3 px-6 pb-2 sm:grid-cols-3 lg:grid-cols-5">
                    <div
                        v-for="total in [
                            ['Vendido', reporte.cuadre.vendido],
                            ['Cobrado', reporte.cuadre.cobrado],
                            ['Facturado', reporte.cuadre.facturado],
                            ['Devuelto', reporte.cuadre.devuelto],
                            ['Abonos pendientes', reporte.cuadre.anticipos],
                        ]"
                        :key="total[0]"
                    >
                        <dt class="text-xs text-muted-foreground">
                            {{ total[0] }}
                        </dt>
                        <dd class="font-medium tabular-nums">
                            {{ formatearMoneda(total[1]) }}
                        </dd>
                    </div>
                </dl>
                <div
                    v-if="reporte.cuadre.diferencias.length > 0"
                    class="overflow-x-auto"
                >
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-y bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="px-4 py-3">Reserva</th>
                                <th class="px-4 py-3">Motivo</th>
                                <th class="px-4 py-3 text-right">Vendido</th>
                                <th class="px-4 py-3 text-right">Cobrado</th>
                                <th class="px-4 py-3 text-right">Facturado</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="diferencia in reporte.cuadre.diferencias"
                                :key="`${diferencia.codigo_reserva}-${diferencia.motivo}`"
                            >
                                <td
                                    class="px-4 py-3 font-mono text-xs whitespace-nowrap"
                                >
                                    {{ diferencia.codigo_reserva }}
                                </td>
                                <td class="px-4 py-3">
                                    {{ diferencia.motivo }}
                                </td>
                                <td class="px-4 py-3 text-right">
                                    {{ formatearMoneda(diferencia.vendido) }}
                                </td>
                                <td class="px-4 py-3 text-right">
                                    {{ formatearMoneda(diferencia.cobrado) }}
                                </td>
                                <td class="px-4 py-3 text-right">
                                    {{
                                        diferencia.facturado === null
                                            ? '—'
                                            : formatearMoneda(
                                                  diferencia.facturado,
                                              )
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
