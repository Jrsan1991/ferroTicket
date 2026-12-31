<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Check, CreditCard, Eye, Plus, Search, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import {
    index,
    show,
    store,
    update,
} from '@/actions/App/Http/Controllers/PagoController';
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
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type {
    EstadoPago,
    PagoDetalle,
    PermisosPagos,
    ReservaPagable,
} from '@/types';

type Props = {
    pagos: PagoDetalle[];
    reservasPagables: ReservaPagable[];
    permisos: PermisosPagos;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Pagos', href: index() }],
    },
});

const METODOS_PAGO = ['Efectivo', 'Tarjeta', 'Transferencia'];

const busqueda = ref('');
const filtroEstado = ref<'TODOS' | EstadoPago>('TODOS');
const dialogoRegistroAbierto = ref(false);
const pagoParaResolver = ref<PagoDetalle | null>(null);
const estadoObjetivo = ref<'Aprobado' | 'Rechazado'>('Aprobado');
const dialogoResolverAbierto = ref(false);

const formulario = useForm({
    id_reserva: '',
    monto: '',
    metodo_pago: 'Efectivo',
    referencia_transaccion: '',
    estado_pago: 'Aprobado',
});

const formularioResolver = useForm<{
    estado_pago: string;
    id_reserva?: string;
    monto?: string;
}>({ estado_pago: 'Aprobado' });

// Filtra los pagos por código de reserva, referencia y estado seleccionado.
const pagosFiltrados = computed(() => {
    const termino = busqueda.value.trim().toLowerCase();

    return props.pagos.filter((pago) => {
        if (
            filtroEstado.value !== 'TODOS' &&
            pago.estado_pago !== filtroEstado.value
        ) {
            return false;
        }

        if (!termino) {
            return true;
        }

        return [
            pago.reserva?.codigo_reserva ?? '',
            pago.referencia_transaccion ?? '',
            pago.metodo_pago,
        ].some((campo) => campo.toLowerCase().includes(termino));
    });
});

const reservaSeleccionada = computed(() =>
    props.reservasPagables.find(
        (reserva) => String(reserva.id_reserva) === formulario.id_reserva,
    ),
);

// Precarga el monto con el saldo pendiente al elegir una reserva.
watch(
    () => formulario.id_reserva,
    () => {
        if (reservaSeleccionada.value) {
            formulario.monto =
                reservaSeleccionada.value.saldo_pendiente.toFixed(2);
        }
    },
);

// Devuelve las clases visuales según el estado del pago.
function clasesEstado(estado: EstadoPago): string {
    switch (estado) {
        case 'Aprobado':
            return 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300';
        case 'Pendiente':
            return 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300';
        case 'Rechazado':
            return 'border-red-200 bg-red-50 text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300';
    }
}

// Formatea un valor monetario en dólares estadounidenses.
function formatearMoneda(valor: string | number): string {
    return new Intl.NumberFormat('es-EC', {
        style: 'currency',
        currency: 'USD',
    }).format(Number(valor));
}

// Formatea una fecha ISO en formato legible en español.
function formatearFechaHora(fecha: string | null): string {
    if (!fecha) {
        return 'Sin acreditar';
    }

    return new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(fecha));
}

// Abre el formulario vacío para registrar un nuevo pago.
function abrirRegistro(): void {
    formulario.reset();
    formulario.clearErrors();
    dialogoRegistroAbierto.value = true;
}

// Envía el pago al servidor, omitiendo la referencia si está vacía.
function registrar(): void {
    formulario
        .transform((datos) => ({
            ...datos,
            referencia_transaccion: datos.referencia_transaccion || null,
        }))
        .submit(store(), {
            preserveScroll: true,
            onSuccess: () => {
                dialogoRegistroAbierto.value = false;
            },
        });
}

// Abre el diálogo para aprobar o rechazar un pago pendiente.
function solicitarResolucion(
    pago: PagoDetalle,
    estado: 'Aprobado' | 'Rechazado',
): void {
    pagoParaResolver.value = pago;
    estadoObjetivo.value = estado;
    formularioResolver.estado_pago = estado;
    formularioResolver.clearErrors();
    dialogoResolverAbierto.value = true;
}

// Envía la resolución del pago y cierra el diálogo al terminar.
function resolver(): void {
    if (!pagoParaResolver.value) {
        return;
    }

    formularioResolver.submit(update(pagoParaResolver.value.id_pago), {
        preserveScroll: true,
        onSuccess: () => {
            dialogoResolverAbierto.value = false;
            pagoParaResolver.value = null;
        },
    });
}
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
        <Head title="Pagos" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                title="Pagos"
                :description="
                    permisos.verTodos
                        ? 'Registra y concilia los pagos de las reservas.'
                        : 'Consulta los pagos de tus reservas.'
                "
            />

            <Button
                v-if="permisos.registrar"
                data-test="registrar-pago"
                @click="abrirRegistro"
            >
                <Plus class="size-4" />
                <span>Registrar pago</span>
            </Button>
        </div>

        <Card>
            <CardHeader class="border-b pb-4">
                <div
                    class="flex flex-col justify-between gap-4 md:flex-row md:items-center"
                >
                    <div>
                        <CardTitle class="text-base"
                            >Listado de pagos</CardTitle
                        >
                        <CardDescription>
                            Mostrando {{ pagosFiltrados.length }} de
                            {{ pagos.length }} pagos
                        </CardDescription>
                    </div>

                    <div
                        class="flex flex-col gap-3 sm:flex-row sm:items-center"
                    >
                        <div class="relative w-full sm:w-64">
                            <Search
                                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <Input
                                v-model="busqueda"
                                type="search"
                                placeholder="Buscar reserva o referencia..."
                                class="pl-9"
                                data-test="buscar-pagos-input"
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
                                <SelectItem value="Aprobado"
                                    >Aprobado</SelectItem
                                >
                                <SelectItem value="Rechazado"
                                    >Rechazado</SelectItem
                                >
                            </SelectContent>
                        </Select>
                    </div>
                </div>
            </CardHeader>

            <CardContent class="p-0">
                <div
                    v-if="pagosFiltrados.length === 0"
                    class="flex flex-col items-center justify-center gap-3 px-6 py-14 text-center"
                >
                    <div
                        class="flex size-12 items-center justify-center rounded-full bg-muted"
                    >
                        <CreditCard class="size-6 text-muted-foreground" />
                    </div>
                    <p class="font-medium text-foreground">
                        {{
                            pagos.length === 0
                                ? 'Aún no hay pagos registrados'
                                : 'No se encontraron pagos con esos filtros'
                        }}
                    </p>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-b bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="px-4 py-3">Reserva</th>
                                <th class="px-4 py-3">Monto</th>
                                <th class="px-4 py-3">Método</th>
                                <th class="px-4 py-3">Fecha de pago</th>
                                <th class="px-4 py-3">Estado</th>
                                <th class="px-4 py-3 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="pago in pagosFiltrados"
                                :key="pago.id_pago"
                                class="transition-colors hover:bg-muted/30"
                                :data-test="`fila-pago-${pago.id_pago}`"
                            >
                                <td class="px-4 py-3.5 align-middle">
                                    <div
                                        class="font-mono text-xs font-semibold"
                                    >
                                        {{ pago.reserva?.codigo_reserva }}
                                    </div>
                                    <div
                                        v-if="pago.referencia_transaccion"
                                        class="mt-0.5 text-xs text-muted-foreground"
                                    >
                                        Ref. {{ pago.referencia_transaccion }}
                                    </div>
                                </td>
                                <td
                                    class="px-4 py-3.5 align-middle font-medium whitespace-nowrap"
                                >
                                    {{ formatearMoneda(pago.monto) }}
                                </td>
                                <td class="px-4 py-3.5 align-middle">
                                    {{ pago.metodo_pago }}
                                </td>
                                <td
                                    class="px-4 py-3.5 align-middle text-xs whitespace-nowrap text-muted-foreground"
                                >
                                    {{ formatearFechaHora(pago.fecha_pago) }}
                                </td>
                                <td class="px-4 py-3.5 align-middle">
                                    <Badge
                                        variant="outline"
                                        :class="clasesEstado(pago.estado_pago)"
                                    >
                                        {{ pago.estado_pago }}
                                    </Badge>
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
                                                :href="show(pago.id_pago)"
                                                prefetch
                                                :data-test="`ver-pago-${pago.id_pago}`"
                                            >
                                                <Eye class="size-3.5" />
                                                <span>Ver</span>
                                            </Link>
                                        </Button>
                                        <template
                                            v-if="
                                                permisos.editar &&
                                                pago.estado_pago === 'Pendiente'
                                            "
                                        >
                                            <Button
                                                size="sm"
                                                :data-test="`aprobar-pago-${pago.id_pago}`"
                                                @click="
                                                    solicitarResolucion(
                                                        pago,
                                                        'Aprobado',
                                                    )
                                                "
                                            >
                                                <Check class="size-3.5" />
                                                <span>Aprobar</span>
                                            </Button>
                                            <Button
                                                variant="destructive"
                                                size="sm"
                                                :data-test="`rechazar-pago-${pago.id_pago}`"
                                                @click="
                                                    solicitarResolucion(
                                                        pago,
                                                        'Rechazado',
                                                    )
                                                "
                                            >
                                                <X class="size-3.5" />
                                                <span>Rechazar</span>
                                            </Button>
                                        </template>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </CardContent>
        </Card>

        <!-- Diálogo para registrar un pago -->
        <Dialog v-model:open="dialogoRegistroAbierto">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <form class="space-y-6" @submit.prevent="registrar">
                    <DialogHeader class="space-y-2">
                        <DialogTitle>Registrar pago</DialogTitle>
                        <DialogDescription>
                            Un pago aprobado que cubra el saldo confirma la
                            reserva y emite sus boletos.
                        </DialogDescription>
                    </DialogHeader>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2 sm:col-span-2">
                            <Label>Reserva *</Label>
                            <Select v-model="formulario.id_reserva">
                                <SelectTrigger data-test="select-reserva">
                                    <SelectValue
                                        placeholder="Selecciona una reserva pendiente"
                                    />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="reserva in reservasPagables"
                                        :key="reserva.id_reserva"
                                        :value="String(reserva.id_reserva)"
                                    >
                                        {{ reserva.codigo_reserva }} · saldo
                                        {{
                                            formatearMoneda(
                                                reserva.saldo_pendiente,
                                            )
                                        }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <p
                                v-if="reservasPagables.length === 0"
                                class="text-xs text-muted-foreground"
                            >
                                No hay reservas pendientes de pago.
                            </p>
                            <InputError
                                :message="formulario.errors.id_reserva"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label for="pago-monto">Monto (USD) *</Label>
                            <Input
                                id="pago-monto"
                                v-model="formulario.monto"
                                type="number"
                                step="0.01"
                                min="0.01"
                                required
                            />
                            <InputError :message="formulario.errors.monto" />
                        </div>

                        <div class="grid gap-2">
                            <Label>Método de pago *</Label>
                            <Select v-model="formulario.metodo_pago">
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="metodo in METODOS_PAGO"
                                        :key="metodo"
                                        :value="metodo"
                                    >
                                        {{ metodo }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError
                                :message="formulario.errors.metodo_pago"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label for="pago-referencia">Referencia</Label>
                            <Input
                                id="pago-referencia"
                                v-model="formulario.referencia_transaccion"
                                maxlength="80"
                            />
                            <InputError
                                :message="
                                    formulario.errors.referencia_transaccion
                                "
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label>Estado inicial</Label>
                            <Select v-model="formulario.estado_pago">
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="Aprobado"
                                        >Aprobado</SelectItem
                                    >
                                    <SelectItem value="Pendiente"
                                        >Pendiente</SelectItem
                                    >
                                </SelectContent>
                            </Select>
                            <InputError
                                :message="formulario.errors.estado_pago"
                            />
                        </div>
                    </div>

                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button type="button" variant="secondary"
                                >Cancelar</Button
                            >
                        </DialogClose>
                        <Button
                            type="submit"
                            :disabled="
                                formulario.processing || !formulario.id_reserva
                            "
                            data-test="guardar-pago"
                        >
                            {{
                                formulario.processing
                                    ? 'Registrando...'
                                    : 'Registrar'
                            }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Diálogo de confirmación para aprobar o rechazar un pago -->
        <Dialog v-model:open="dialogoResolverAbierto">
            <DialogContent>
                <DialogHeader class="space-y-3">
                    <DialogTitle>
                        {{
                            estadoObjetivo === 'Aprobado'
                                ? '¿Aprobar este pago?'
                                : '¿Rechazar este pago?'
                        }}
                    </DialogTitle>
                    <DialogDescription>
                        Pago de
                        <strong class="text-foreground">{{
                            pagoParaResolver
                                ? formatearMoneda(pagoParaResolver.monto)
                                : ''
                        }}</strong>
                        de la reserva
                        <span class="font-mono">{{
                            pagoParaResolver?.reserva?.codigo_reserva
                        }}</span
                        >.
                        {{
                            estadoObjetivo === 'Aprobado'
                                ? 'Si cubre el saldo, la reserva se confirmará.'
                                : 'Esta acción no se puede deshacer.'
                        }}
                    </DialogDescription>
                    <InputError
                        :message="
                            formularioResolver.errors.id_reserva ??
                            formularioResolver.errors.monto
                        "
                    />
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary"
                            >Cancelar</Button
                        >
                    </DialogClose>
                    <Button
                        :variant="
                            estadoObjetivo === 'Aprobado'
                                ? 'default'
                                : 'destructive'
                        "
                        :disabled="formularioResolver.processing"
                        data-test="confirmar-resolver-pago"
                        @click="resolver"
                    >
                        {{
                            estadoObjetivo === 'Aprobado'
                                ? 'Confirmar aprobación'
                                : 'Confirmar rechazo'
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
