<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    BadgeCheck,
    CalendarCheck,
    CircleDollarSign,
    Clock,
    Ticket,
    TrainFront,
} from '@lucide/vue';
import { computed } from 'vue';
import { index as atractivosIndex } from '@/actions/App/Http/Controllers/AtractivoTuristicoController';
import {
    index as reservasIndex,
    show as mostrarReserva,
} from '@/actions/App/Http/Controllers/ReservaController';
import {
    index as viajesIndex,
    show as mostrarViaje,
} from '@/actions/App/Http/Controllers/ViajeController';
import Heading from '@/components/Heading.vue';
import TableroEjecutivo from '@/components/tablero/TableroEjecutivo.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { dashboard } from '@/routes';
import type { Reserva, Tablero, ViajeDetalle } from '@/types';

type Props = {
    alcanceGlobal: boolean;
    indicadores: {
        reservasPendientes: number;
        reservasConfirmadas: number;
        boletosVigentes: number;
        proximosViajes: number;
        atractivosAutorizados: number;
        ingresos: number | null;
    };
    proximosViajes: ViajeDetalle[];
    reservasRecientes: Reserva[];
    /** Solo para quien puede ver los reportes. */
    tablero: Tablero | null;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard(),
            },
        ],
    },
});

const tarjetas = computed(() => [
    {
        titulo: props.alcanceGlobal
            ? 'Reservas pendientes'
            : 'Mis reservas pendientes',
        valor: props.indicadores.reservasPendientes,
        detalle: 'A la espera de pago',
        icono: Clock,
        clase: 'text-amber-600 dark:text-amber-400',
    },
    {
        titulo: props.alcanceGlobal
            ? 'Reservas confirmadas'
            : 'Mis reservas confirmadas',
        valor: props.indicadores.reservasConfirmadas,
        detalle: 'Pagadas y con boletos emitidos',
        icono: CalendarCheck,
        clase: 'text-emerald-600 dark:text-emerald-400',
    },
    {
        titulo: 'Boletos vigentes',
        valor: props.indicadores.boletosVigentes,
        detalle: 'Habilitados para abordar',
        icono: Ticket,
        clase: 'text-sky-600 dark:text-sky-400',
    },
    {
        titulo: 'Próximos viajes',
        valor: props.indicadores.proximosViajes,
        detalle: 'Programados a futuro',
        icono: TrainFront,
        clase: 'text-muted-foreground',
    },
    {
        titulo: 'Atractivos autorizados',
        valor: props.indicadores.atractivosAutorizados,
        detalle: 'Publicados en la vitrina',
        icono: BadgeCheck,
        clase: 'text-muted-foreground',
    },
]);

// Formatea un valor monetario en dólares estadounidenses.
function formatearMoneda(valor: number | string): string {
    return new Intl.NumberFormat('es-EC', {
        style: 'currency',
        currency: 'USD',
    }).format(Number(valor));
}

// Formatea una fecha ISO en formato legible en español.
function formatearFechaHora(fecha: string): string {
    return new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(fecha));
}
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
        <Head title="Dashboard" />

        <Heading
            title="Panel principal"
            :description="
                alcanceGlobal
                    ? 'Resumen general de la operación del servicio ferroviario.'
                    : 'Resumen de tus reservas y de los próximos viajes.'
            "
        />

        <TableroEjecutivo v-if="tablero" :tablero="tablero" />

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <Card
                v-for="tarjeta in tarjetas"
                :key="tarjeta.titulo"
                class="py-4"
            >
                <CardHeader
                    class="flex flex-row items-center justify-between pb-2"
                >
                    <CardDescription>{{ tarjeta.titulo }}</CardDescription>
                    <component
                        :is="tarjeta.icono"
                        class="size-4"
                        :class="tarjeta.clase"
                    />
                </CardHeader>
                <CardContent>
                    <div class="text-2xl font-semibold">
                        {{ tarjeta.valor }}
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">
                        {{ tarjeta.detalle }}
                    </p>
                </CardContent>
            </Card>

            <!-- El tablero ya muestra los ingresos, por periodo y sin devoluciones. -->
            <Card v-if="indicadores.ingresos !== null && !tablero" class="py-4">
                <CardHeader
                    class="flex flex-row items-center justify-between pb-2"
                >
                    <CardDescription>Ingresos aprobados</CardDescription>
                    <CircleDollarSign
                        class="size-4 text-emerald-600 dark:text-emerald-400"
                    />
                </CardHeader>
                <CardContent>
                    <div class="text-2xl font-semibold">
                        {{ formatearMoneda(indicadores.ingresos) }}
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Suma de pagos aprobados
                    </p>
                </CardContent>
            </Card>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <Card>
                <CardHeader
                    class="flex flex-row items-center justify-between border-b pb-4"
                >
                    <CardTitle class="text-base">Próximos viajes</CardTitle>
                    <Button variant="ghost" size="sm" as-child>
                        <Link :href="viajesIndex()">Ver todos</Link>
                    </Button>
                </CardHeader>
                <CardContent class="p-0">
                    <p
                        v-if="proximosViajes.length === 0"
                        class="px-6 py-8 text-center text-sm text-muted-foreground"
                    >
                        No hay viajes programados por el momento.
                    </p>
                    <ul v-else class="divide-y text-sm">
                        <li
                            v-for="viaje in proximosViajes"
                            :key="viaje.id_viaje"
                            class="flex items-center justify-between gap-3 px-6 py-3"
                        >
                            <div>
                                <Link
                                    :href="mostrarViaje(viaje.id_viaje)"
                                    class="font-medium underline-offset-4 hover:underline"
                                >
                                    {{ viaje.ruta?.estacion_origen }} →
                                    {{ viaje.ruta?.estacion_destino }}
                                </Link>
                                <div class="text-xs text-muted-foreground">
                                    {{
                                        formatearFechaHora(
                                            viaje.fecha_hora_salida,
                                        )
                                    }}
                                </div>
                            </div>
                            <Badge variant="secondary">
                                {{ viaje.asientos_disponibles }} asientos
                            </Badge>
                        </li>
                    </ul>
                </CardContent>
            </Card>

            <Card>
                <CardHeader
                    class="flex flex-row items-center justify-between border-b pb-4"
                >
                    <CardTitle class="text-base">
                        {{
                            alcanceGlobal
                                ? 'Reservas recientes'
                                : 'Mis reservas recientes'
                        }}
                    </CardTitle>
                    <Button variant="ghost" size="sm" as-child>
                        <Link :href="reservasIndex()">Ver todas</Link>
                    </Button>
                </CardHeader>
                <CardContent class="p-0">
                    <p
                        v-if="reservasRecientes.length === 0"
                        class="px-6 py-8 text-center text-sm text-muted-foreground"
                    >
                        Aún no hay reservas registradas.
                    </p>
                    <ul v-else class="divide-y text-sm">
                        <li
                            v-for="reserva in reservasRecientes"
                            :key="reserva.id_reserva"
                            class="flex items-center justify-between gap-3 px-6 py-3"
                        >
                            <div>
                                <Link
                                    :href="mostrarReserva(reserva.id_reserva)"
                                    class="font-mono text-xs font-semibold underline-offset-4 hover:underline"
                                >
                                    {{ reserva.codigo_reserva }}
                                </Link>
                                <div class="text-xs text-muted-foreground">
                                    {{ reserva.viaje?.ruta?.estacion_origen }}
                                    →
                                    {{ reserva.viaje?.ruta?.estacion_destino }}
                                    <template v-if="alcanceGlobal">
                                        ·
                                        {{
                                            reserva.usuario?.name ??
                                            reserva.nombre_contacto ??
                                            'Invitado'
                                        }}
                                    </template>
                                </div>
                            </div>
                            <div class="text-right">
                                <div class="font-medium">
                                    {{ formatearMoneda(reserva.monto_total) }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ reserva.estado_reserva }}
                                </div>
                            </div>
                        </li>
                    </ul>
                </CardContent>
            </Card>
        </div>

        <div>
            <Button variant="outline" size="sm" as-child>
                <Link :href="atractivosIndex()">
                    <BadgeCheck class="size-4" />
                    <span>Explorar atractivos turísticos</span>
                </Link>
            </Button>
        </div>
    </div>
</template>
