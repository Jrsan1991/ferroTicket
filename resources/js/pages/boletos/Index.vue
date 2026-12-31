<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import {
    Ban,
    CheckCircle2,
    Clock,
    Eye,
    Search,
    Ticket,
    TrainFront,
    XCircle,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    index,
    show,
    update,
} from '@/actions/App/Http/Controllers/BoletoController';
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
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { Boleto, EstadoBoleto } from '@/types';

type Props = {
    boletos: Boleto[];
    puedeAnular: boolean;
    puedeVerTodos: boolean;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Boletos',
                href: index(),
            },
        ],
    },
});

const busqueda = ref('');
const filtroEstado = ref<'TODOS' | EstadoBoleto>('TODOS');
const boletoParaAnular = ref<Boleto | null>(null);
const dialogoAnularAbierto = ref(false);

// Filtra los boletos por código, reserva, pasajero, ruta y estado seleccionado.
const boletosFiltrados = computed(() => {
    const termino = busqueda.value.trim().toLowerCase();

    return props.boletos.filter((boleto) => {
        if (
            filtroEstado.value !== 'TODOS' &&
            boleto.estado_boleto !== filtroEstado.value
        ) {
            return false;
        }

        if (!termino) {
            return true;
        }

        const nombrePasajero = boleto.pasajero
            ? `${boleto.pasajero.nombre} ${boleto.pasajero.apellido}`
            : '';
        const identificacion = boleto.pasajero?.identificacion ?? '';
        const codigoReserva = boleto.reserva?.codigo_reserva ?? '';
        const ruta = boleto.reserva?.viaje?.ruta;
        const textoRuta = ruta
            ? `${ruta.nombre} ${ruta.estacion_origen} ${ruta.estacion_destino}`
            : '';

        return [
            boleto.codigo_boleto,
            codigoReserva,
            nombrePasajero,
            identificacion,
            textoRuta,
        ].some((campo) => campo.toLowerCase().includes(termino));
    });
});

// Calcula métricas rápidas por estado sobre el total de boletos recibidos.
const resumen = computed(() => ({
    total: props.boletos.length,
    emitidos: props.boletos.filter((b) => b.estado_boleto === 'Emitido').length,
    pendientes: props.boletos.filter((b) => b.estado_boleto === 'Pendiente')
        .length,
    usados: props.boletos.filter((b) => b.estado_boleto === 'Usado').length,
    anulados: props.boletos.filter((b) => b.estado_boleto === 'Anulado').length,
}));

// Determina si el boleto aún ocupa asiento y puede ser anulado.
function puedeAnularseBoleto(boleto: Boleto): boolean {
    return (
        props.puedeAnular &&
        (boleto.estado_boleto === 'Pendiente' ||
            boleto.estado_boleto === 'Emitido')
    );
}

// Abre el diálogo de confirmación para anular el boleto seleccionado.
function solicitarAnulacion(boleto: Boleto): void {
    boletoParaAnular.value = boleto;
    dialogoAnularAbierto.value = true;
}

// Cierra el diálogo tras completar o cancelar la anulación.
function cerrarDialogoAnulacion(): void {
    dialogoAnularAbierto.value = false;
    boletoParaAnular.value = null;
}

// Devuelve las clases visuales correspondientes a cada estado del boleto.
function clasesEstado(estado: EstadoBoleto): string {
    switch (estado) {
        case 'Emitido':
            return 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300';
        case 'Pendiente':
            return 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300';
        case 'Usado':
            return 'border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-500/30 dark:bg-sky-500/10 dark:text-sky-300';
        case 'Anulado':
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
        return 'Sin emitir';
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
        <Head title="Boletos" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                title="Boletos ferroviarios"
                :description="
                    puedeVerTodos
                        ? 'Consulta, verifica y gestiona todos los boletos emitidos en el sistema.'
                        : 'Consulta el estado y los detalles de los boletos asociados a tus reservas.'
                "
            />
        </div>

        <!-- Tarjetas de resumen por estado -->
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Card class="py-4">
                <CardHeader
                    class="flex flex-row items-center justify-between pb-2"
                >
                    <CardDescription>Total de boletos</CardDescription>
                    <Ticket class="size-4 text-muted-foreground" />
                </CardHeader>
                <CardContent>
                    <div class="text-2xl font-semibold">
                        {{ resumen.total }}
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Registrados en la vista actual
                    </p>
                </CardContent>
            </Card>

            <Card class="py-4">
                <CardHeader
                    class="flex flex-row items-center justify-between pb-2"
                >
                    <CardDescription>Emitidos (vigentes)</CardDescription>
                    <CheckCircle2
                        class="size-4 text-emerald-600 dark:text-emerald-400"
                    />
                </CardHeader>
                <CardContent>
                    <div class="text-2xl font-semibold">
                        {{ resumen.emitidos }}
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Habilitados para abordaje
                    </p>
                </CardContent>
            </Card>

            <Card class="py-4">
                <CardHeader
                    class="flex flex-row items-center justify-between pb-2"
                >
                    <CardDescription>Pendientes de pago</CardDescription>
                    <Clock class="size-4 text-amber-600 dark:text-amber-400" />
                </CardHeader>
                <CardContent>
                    <div class="text-2xl font-semibold">
                        {{ resumen.pendientes }}
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">
                        A la espera de confirmación
                    </p>
                </CardContent>
            </Card>

            <Card class="py-4">
                <CardHeader
                    class="flex flex-row items-center justify-between pb-2"
                >
                    <CardDescription>Usados / Anulados</CardDescription>
                    <XCircle class="size-4 text-muted-foreground" />
                </CardHeader>
                <CardContent>
                    <div class="text-2xl font-semibold">
                        {{ resumen.usados }} / {{ resumen.anulados }}
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Abordados o liberados
                    </p>
                </CardContent>
            </Card>
        </div>

        <!-- Filtros y tabla principal de boletos -->
        <Card>
            <CardHeader class="border-b pb-4">
                <div
                    class="flex flex-col justify-between gap-4 md:flex-row md:items-center"
                >
                    <div>
                        <CardTitle class="text-base"
                            >Listado de boletos</CardTitle
                        >
                        <CardDescription>
                            Mostrando {{ boletosFiltrados.length }} de
                            {{ boletos.length }} boletos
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
                                placeholder="Buscar código, pasajero o ruta..."
                                class="pl-9"
                                data-test="buscar-boletos-input"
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
                                <SelectItem value="Emitido">Emitido</SelectItem>
                                <SelectItem value="Pendiente"
                                    >Pendiente</SelectItem
                                >
                                <SelectItem value="Usado">Usado</SelectItem>
                                <SelectItem value="Anulado">Anulado</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>
            </CardHeader>

            <CardContent class="p-0">
                <!-- Estado vacío sin boletos o sin coincidencias -->
                <div
                    v-if="boletosFiltrados.length === 0"
                    class="flex flex-col items-center justify-center gap-3 px-6 py-14 text-center"
                >
                    <div
                        class="flex size-12 items-center justify-center rounded-full bg-muted"
                    >
                        <Ticket class="size-6 text-muted-foreground" />
                    </div>
                    <div class="space-y-1">
                        <p class="font-medium text-foreground">
                            {{
                                boletos.length === 0
                                    ? 'Aún no hay boletos registrados'
                                    : 'No se encontraron boletos con esos filtros'
                            }}
                        </p>
                        <p class="max-w-md text-sm text-muted-foreground">
                            {{
                                boletos.length === 0
                                    ? 'Los boletos se generan automáticamente cuando se crea y confirma una reserva de viaje.'
                                    : 'Prueba con otro término de búsqueda o restablece el filtro de estado.'
                            }}
                        </p>
                    </div>
                    <Button
                        v-if="boletos.length > 0"
                        variant="outline"
                        size="sm"
                        @click="limpiarFiltros"
                    >
                        Limpiar filtros
                    </Button>
                </div>

                <!-- Tabla responsiva de boletos -->
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-b bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="px-4 py-3">Código / Reserva</th>
                                <th class="px-4 py-3">Pasajero</th>
                                <th class="px-4 py-3">Ruta y salida</th>
                                <th class="px-4 py-3">Precio</th>
                                <th class="px-4 py-3">Estado</th>
                                <th class="px-4 py-3">Emisión</th>
                                <th class="px-4 py-3 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="boleto in boletosFiltrados"
                                :key="boleto.id_boleto"
                                class="transition-colors hover:bg-muted/30"
                                :data-test="`fila-boleto-${boleto.id_boleto}`"
                            >
                                <td class="px-4 py-3.5 align-middle">
                                    <div
                                        class="font-mono text-xs font-semibold text-foreground"
                                    >
                                        {{ boleto.codigo_boleto }}
                                    </div>
                                    <div
                                        v-if="boleto.reserva"
                                        class="mt-0.5 text-xs text-muted-foreground"
                                    >
                                        Reserva:
                                        <span class="font-mono">{{
                                            boleto.reserva.codigo_reserva
                                        }}</span>
                                    </div>
                                </td>

                                <td class="px-4 py-3.5 align-middle">
                                    <template v-if="boleto.pasajero">
                                        <div
                                            class="font-medium text-foreground"
                                        >
                                            {{ boleto.pasajero.nombre }}
                                            {{ boleto.pasajero.apellido }}
                                        </div>
                                        <div
                                            class="mt-0.5 text-xs text-muted-foreground"
                                        >
                                            ID:
                                            {{ boleto.pasajero.identificacion }}
                                            ·
                                            {{ boleto.pasajero.tipo_pasajero }}
                                        </div>
                                    </template>
                                    <span
                                        v-else
                                        class="text-xs text-muted-foreground"
                                    >
                                        Sin datos de pasajero
                                    </span>
                                </td>

                                <td class="px-4 py-3.5 align-middle">
                                    <template
                                        v-if="boleto.reserva?.viaje?.ruta"
                                    >
                                        <div
                                            class="flex items-center gap-1.5 font-medium text-foreground"
                                        >
                                            <TrainFront
                                                class="size-3.5 shrink-0 text-muted-foreground"
                                            />
                                            <span>
                                                {{
                                                    boleto.reserva.viaje.ruta
                                                        .estacion_origen
                                                }}
                                                →
                                                {{
                                                    boleto.reserva.viaje.ruta
                                                        .estacion_destino
                                                }}
                                            </span>
                                        </div>
                                        <div
                                            class="mt-0.5 text-xs text-muted-foreground"
                                        >
                                            {{
                                                formatearFechaHora(
                                                    boleto.reserva.viaje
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

                                <td
                                    class="px-4 py-3.5 align-middle font-medium whitespace-nowrap"
                                >
                                    {{ formatearMoneda(boleto.precio) }}
                                </td>

                                <td class="px-4 py-3.5 align-middle">
                                    <Badge
                                        variant="outline"
                                        :class="
                                            clasesEstado(boleto.estado_boleto)
                                        "
                                    >
                                        {{ boleto.estado_boleto }}
                                    </Badge>
                                </td>

                                <td
                                    class="px-4 py-3.5 align-middle text-xs whitespace-nowrap text-muted-foreground"
                                >
                                    {{
                                        formatearFechaHora(boleto.fecha_emision)
                                    }}
                                </td>

                                <td class="px-4 py-3.5 text-right align-middle">
                                    <div
                                        class="flex items-center justify-end gap-2"
                                    >
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            as-child
                                        >
                                            <Link
                                                :href="show(boleto.id_boleto)"
                                                prefetch
                                                :data-test="`ver-boleto-${boleto.id_boleto}`"
                                            >
                                                <Eye class="size-3.5" />
                                                <span>Ver</span>
                                            </Link>
                                        </Button>

                                        <Button
                                            v-if="puedeAnularseBoleto(boleto)"
                                            variant="destructive"
                                            size="sm"
                                            :data-test="`anular-boleto-${boleto.id_boleto}`"
                                            @click="solicitarAnulacion(boleto)"
                                        >
                                            <Ban class="size-3.5" />
                                            <span>Anular</span>
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </CardContent>
        </Card>

        <!-- Diálogo de confirmación para anular un boleto -->
        <Dialog v-model:open="dialogoAnularAbierto">
            <DialogContent>
                <Form
                    v-if="boletoParaAnular"
                    v-bind="update.form.patch(boletoParaAnular.id_boleto)"
                    :options="{ preserveScroll: true }"
                    class="space-y-6"
                    @success="cerrarDialogoAnulacion"
                    v-slot="{ processing }"
                >
                    <input type="hidden" name="estado_boleto" value="Anulado" />

                    <DialogHeader class="space-y-3">
                        <DialogTitle>¿Anular este boleto?</DialogTitle>
                        <DialogDescription>
                            Estás por anular el boleto
                            <span
                                class="font-mono font-semibold text-foreground"
                            >
                                {{ boletoParaAnular.codigo_boleto }}
                            </span>
                            <template v-if="boletoParaAnular.pasajero">
                                de
                                <strong class="text-foreground">
                                    {{ boletoParaAnular.pasajero.nombre }}
                                    {{ boletoParaAnular.pasajero.apellido }}
                                </strong>
                            </template>
                            . Esta acción liberará el asiento en el viaje y
                            quedará registrada en la bitácora de auditoría.
                        </DialogDescription>
                    </DialogHeader>

                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button
                                type="button"
                                variant="secondary"
                                @click="cerrarDialogoAnulacion"
                            >
                                Cancelar
                            </Button>
                        </DialogClose>

                        <Button
                            type="submit"
                            variant="destructive"
                            :disabled="processing"
                            data-test="confirmar-anular-boleto"
                        >
                            {{
                                processing
                                    ? 'Anulando...'
                                    : 'Confirmar anulación'
                            }}
                        </Button>
                    </DialogFooter>
                </Form>
            </DialogContent>
        </Dialog>
    </div>
</template>
