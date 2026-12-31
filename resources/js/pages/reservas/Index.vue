<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { CalendarCheck, Eye, Plus, Search, TrainFront } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    create,
    index,
    show,
} from '@/actions/App/Http/Controllers/ReservaController';
import Heading from '@/components/Heading.vue';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { EstadoReserva, Reserva } from '@/types';

type Props = {
    reservas: Reserva[];
    puedeVerTodas: boolean;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Reservas',
                href: index(),
            },
        ],
    },
});

const busqueda = ref('');
const filtroEstado = ref<'TODOS' | EstadoReserva>('TODOS');

// Filtra las reservas por código, titular, ruta y estado seleccionado.
const reservasFiltradas = computed(() => {
    const termino = busqueda.value.trim().toLowerCase();

    return props.reservas.filter((reserva) => {
        if (
            filtroEstado.value !== 'TODOS' &&
            reserva.estado_reserva !== filtroEstado.value
        ) {
            return false;
        }

        if (!termino) {
            return true;
        }

        const ruta = reserva.viaje?.ruta;

        return [
            reserva.codigo_reserva,
            reserva.usuario?.name ?? reserva.nombre_contacto ?? '',
            ruta
                ? `${ruta.nombre} ${ruta.estacion_origen} ${ruta.estacion_destino}`
                : '',
        ].some((campo) => campo.toLowerCase().includes(termino));
    });
});

// Devuelve las clases visuales correspondientes a cada estado de la reserva.
function clasesEstado(estado: EstadoReserva): string {
    switch (estado) {
        case 'Confirmada':
            return 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300';
        case 'Pendiente':
            return 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300';
        case 'Cancelada':
            return 'border-red-200 bg-red-50 text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300';
    }
}

// Formatea un valor monetario en dólares estadounidenses.
function formatearMoneda(valor: string): string {
    const numero = Number.parseFloat(valor);

    if (Number.isNaN(numero)) {
        return `$${valor}`;
    }

    return new Intl.NumberFormat('es-EC', {
        style: 'currency',
        currency: 'USD',
    }).format(numero);
}

// Formatea una fecha ISO en formato legible en español.
function formatearFechaHora(fecha: string | null | undefined): string {
    if (!fecha) {
        return 'Sin fecha';
    }

    return new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(fecha));
}

// Limpia los filtros activos de búsqueda y estado.
function limpiarFiltros(): void {
    busqueda.value = '';
    filtroEstado.value = 'TODOS';
}
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
        <Head title="Reservas" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                title="Reservas"
                :description="
                    puedeVerTodas
                        ? 'Consulta y gestiona todas las reservas de viajes del sistema.'
                        : 'Consulta el estado de tus reservas de viaje.'
                "
            />

            <Button as-child data-test="nueva-reserva">
                <Link :href="create()">
                    <Plus class="size-4" />
                    <span>Nueva reserva</span>
                </Link>
            </Button>
        </div>

        <Card>
            <CardHeader class="border-b pb-4">
                <div
                    class="flex flex-col justify-between gap-4 md:flex-row md:items-center"
                >
                    <div>
                        <CardTitle class="text-base"
                            >Listado de reservas</CardTitle
                        >
                        <CardDescription>
                            Mostrando {{ reservasFiltradas.length }} de
                            {{ reservas.length }} reservas
                        </CardDescription>
                    </div>

                    <div
                        class="flex flex-col gap-3 sm:flex-row sm:items-center"
                    >
                        <div class="relative w-full sm:w-72">
                            <Search
                                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <Input
                                v-model="busqueda"
                                type="search"
                                placeholder="Buscar código, titular o ruta..."
                                class="pl-9"
                                data-test="buscar-reservas-input"
                            />
                        </div>

                        <Select v-model="filtroEstado">
                            <SelectTrigger
                                class="w-full sm:w-44"
                                aria-label="Filtrar por estado"
                            >
                                <SelectValue placeholder="Estado" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="TODOS"
                                    >Todos los estados</SelectItem
                                >
                                <SelectItem value="Pendiente"
                                    >Pendiente</SelectItem
                                >
                                <SelectItem value="Confirmada"
                                    >Confirmada</SelectItem
                                >
                                <SelectItem value="Cancelada"
                                    >Cancelada</SelectItem
                                >
                            </SelectContent>
                        </Select>
                    </div>
                </div>
            </CardHeader>

            <CardContent class="p-0">
                <div
                    v-if="reservasFiltradas.length === 0"
                    class="flex flex-col items-center justify-center gap-3 px-6 py-14 text-center"
                >
                    <div
                        class="flex size-12 items-center justify-center rounded-full bg-muted"
                    >
                        <CalendarCheck class="size-6 text-muted-foreground" />
                    </div>
                    <div class="space-y-1">
                        <p class="font-medium text-foreground">
                            {{
                                reservas.length === 0
                                    ? 'Aún no hay reservas registradas'
                                    : 'No se encontraron reservas con esos filtros'
                            }}
                        </p>
                        <p class="max-w-md text-sm text-muted-foreground">
                            {{
                                reservas.length === 0
                                    ? 'Crea una nueva reserva para asegurar tus asientos en un viaje programado.'
                                    : 'Prueba con otro término de búsqueda o restablece el filtro de estado.'
                            }}
                        </p>
                    </div>
                    <Button
                        v-if="reservas.length > 0"
                        variant="outline"
                        size="sm"
                        @click="limpiarFiltros"
                    >
                        Limpiar filtros
                    </Button>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-b bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="px-4 py-3">Código</th>
                                <th v-if="puedeVerTodas" class="px-4 py-3">
                                    Titular
                                </th>
                                <th class="px-4 py-3">Ruta y salida</th>
                                <th class="px-4 py-3">Pasajeros</th>
                                <th class="px-4 py-3">Total</th>
                                <th class="px-4 py-3">Estado</th>
                                <th class="px-4 py-3 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="reserva in reservasFiltradas"
                                :key="reserva.id_reserva"
                                class="transition-colors hover:bg-muted/30"
                                :data-test="`fila-reserva-${reserva.id_reserva}`"
                            >
                                <td
                                    class="px-4 py-3.5 align-middle font-mono text-xs font-semibold"
                                >
                                    {{ reserva.codigo_reserva }}
                                </td>

                                <td
                                    v-if="puedeVerTodas"
                                    class="px-4 py-3.5 align-middle"
                                >
                                    <div class="font-medium text-foreground">
                                        {{
                                            reserva.usuario?.name ??
                                            reserva.nombre_contacto ??
                                            'Invitado'
                                        }}
                                    </div>
                                    <div
                                        class="mt-0.5 text-xs text-muted-foreground"
                                    >
                                        {{
                                            reserva.usuario?.email ??
                                            reserva.correo_contacto ??
                                            reserva.canal
                                        }}
                                    </div>
                                </td>

                                <td class="px-4 py-3.5 align-middle">
                                    <template v-if="reserva.viaje?.ruta">
                                        <div
                                            class="flex items-center gap-1.5 font-medium text-foreground"
                                        >
                                            <TrainFront
                                                class="size-3.5 shrink-0 text-muted-foreground"
                                            />
                                            <span>
                                                {{
                                                    reserva.viaje.ruta
                                                        .estacion_origen
                                                }}
                                                →
                                                {{
                                                    reserva.viaje.ruta
                                                        .estacion_destino
                                                }}
                                            </span>
                                        </div>
                                        <div
                                            class="mt-0.5 text-xs text-muted-foreground"
                                        >
                                            {{
                                                formatearFechaHora(
                                                    reserva.viaje
                                                        .fecha_hora_salida,
                                                )
                                            }}
                                        </div>
                                    </template>
                                    <span
                                        v-else
                                        class="text-xs text-muted-foreground"
                                    >
                                        Ruta no disponible
                                    </span>
                                </td>

                                <td class="px-4 py-3.5 align-middle">
                                    {{ reserva.cantidad_pasajeros }}
                                </td>

                                <td
                                    class="px-4 py-3.5 align-middle font-medium whitespace-nowrap"
                                >
                                    {{ formatearMoneda(reserva.monto_total) }}
                                </td>

                                <td class="px-4 py-3.5 align-middle">
                                    <Badge
                                        variant="outline"
                                        :class="
                                            clasesEstado(reserva.estado_reserva)
                                        "
                                    >
                                        {{ reserva.estado_reserva }}
                                    </Badge>
                                </td>

                                <td class="px-4 py-3.5 text-right align-middle">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        as-child
                                    >
                                        <Link
                                            :href="show(reserva.id_reserva)"
                                            prefetch
                                            :data-test="`ver-reserva-${reserva.id_reserva}`"
                                        >
                                            <Eye class="size-3.5" />
                                            <span>Ver</span>
                                        </Link>
                                    </Button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
