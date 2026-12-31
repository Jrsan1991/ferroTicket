<script setup lang="ts">
import { Form, Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { ArrowLeft, Ban, Clock, TrainFront } from '@lucide/vue';
import { computed, ref, watchEffect } from 'vue';
import {
    index,
    show,
    update,
} from '@/actions/App/Http/Controllers/ReservaController';
import { show as mostrarBoleto } from '@/actions/App/Http/Controllers/BoletoController';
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
import type { BreadcrumbItem, EstadoReserva, Reserva } from '@/types';

type Props = {
    reserva: Reserva;
    puedeCancelar: boolean;
};

const props = defineProps<Props>();

const dialogoCancelarAbierto = ref(false);

// Actualiza las migas de pan del layout con el código de la reserva actual.
watchEffect(() => {
    setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
        breadcrumbs: [
            {
                title: 'Reservas',
                href: index(),
            },
            {
                title: props.reserva.codigo_reserva,
                href: show(props.reserva.id_reserva),
            },
        ],
    });
});

const ruta = computed(() => props.reserva.viaje?.ruta);
const pasajeros = computed(() => props.reserva.pasajeros ?? []);
const boletos = computed(() => props.reserva.boletos ?? []);
const pagos = computed(() => props.reserva.pagos ?? []);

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
        return 'No registrada';
    }

    return new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(fecha));
}
</script>

<template>
    <div
        class="mx-auto flex h-full w-full max-w-5xl flex-1 flex-col gap-6 rounded-xl p-4 md:p-6"
    >
        <Head :title="`Reserva ${reserva.codigo_reserva}`" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                :title="`Reserva ${reserva.codigo_reserva}`"
                description="Detalle del viaje, pasajeros, boletos y pagos de la reserva."
            />

            <div class="flex items-center gap-2">
                <Button variant="outline" size="sm" as-child>
                    <Link :href="index()">
                        <ArrowLeft class="size-4" />
                        <span>Volver al listado</span>
                    </Link>
                </Button>

                <Button
                    v-if="puedeCancelar"
                    variant="destructive"
                    size="sm"
                    data-test="cancelar-reserva"
                    @click="dialogoCancelarAbierto = true"
                >
                    <Ban class="size-4" />
                    <span>Cancelar reserva</span>
                </Button>
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">Resumen</CardTitle>
                </CardHeader>
                <CardContent class="space-y-3 text-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-muted-foreground">Estado</span>
                        <Badge
                            variant="outline"
                            :class="clasesEstado(reserva.estado_reserva)"
                        >
                            {{ reserva.estado_reserva }}
                        </Badge>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-muted-foreground">Total</span>
                        <span class="font-semibold">{{
                            formatearMoneda(reserva.monto_total)
                        }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-muted-foreground">Pasajeros</span>
                        <span>{{ reserva.cantidad_pasajeros }}</span>
                    </div>
                    <div
                        v-if="reserva.usuario"
                        class="flex items-center justify-between"
                    >
                        <span class="text-muted-foreground">Titular</span>
                        <span>{{ reserva.usuario.name }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-muted-foreground">Creada</span>
                        <span>{{
                            formatearFechaHora(reserva.created_at)
                        }}</span>
                    </div>
                    <div
                        v-if="
                            reserva.estado_reserva === 'Pendiente' &&
                            reserva.fecha_expiracion
                        "
                        class="flex items-center gap-2 rounded-md bg-amber-50 p-2 text-xs text-amber-700 dark:bg-amber-500/10 dark:text-amber-300"
                    >
                        <Clock class="size-4 shrink-0" />
                        Vence el
                        {{ formatearFechaHora(reserva.fecha_expiracion) }}
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="flex items-center gap-2 text-base">
                        <TrainFront class="size-4" />
                        Viaje
                    </CardTitle>
                </CardHeader>
                <CardContent
                    v-if="ruta && reserva.viaje"
                    class="space-y-3 text-sm"
                >
                    <div class="font-medium">
                        {{ ruta.estacion_origen }} → {{ ruta.estacion_destino }}
                    </div>
                    <div class="text-muted-foreground">{{ ruta.nombre }}</div>
                    <div class="flex items-center justify-between">
                        <span class="text-muted-foreground">Salida</span>
                        <span>{{
                            formatearFechaHora(reserva.viaje.fecha_hora_salida)
                        }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-muted-foreground">Llegada</span>
                        <span>{{
                            formatearFechaHora(reserva.viaje.fecha_hora_llegada)
                        }}</span>
                    </div>
                </CardContent>
            </Card>
        </div>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">Pasajeros y boletos</CardTitle>
                <CardDescription>
                    Un boleto por pasajero; se emiten al confirmarse el pago.
                </CardDescription>
            </CardHeader>
            <CardContent class="p-0">
                <table class="w-full text-left text-sm">
                    <thead
                        class="border-y bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="px-4 py-3">Pasajero</th>
                            <th class="px-4 py-3">Tipo</th>
                            <th class="px-4 py-3">Boleto</th>
                            <th class="px-4 py-3">Precio</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="pasajero in pasajeros"
                            :key="pasajero.id_pasajero"
                        >
                            <td class="px-4 py-3">
                                <div class="font-medium">
                                    {{ pasajero.nombre }}
                                    {{ pasajero.apellido }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ pasajero.identificacion }}
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                {{ pasajero.tipo_pasajero }}
                            </td>
                            <template
                                v-for="boleto in boletos.filter(
                                    (b) =>
                                        b.id_pasajero === pasajero.id_pasajero,
                                )"
                                :key="boleto.id_boleto"
                            >
                                <td class="px-4 py-3">
                                    <Link
                                        :href="mostrarBoleto(boleto.id_boleto)"
                                        class="font-mono text-xs underline-offset-4 hover:underline"
                                    >
                                        {{ boleto.codigo_boleto }}
                                    </Link>
                                    <span
                                        class="ml-2 text-xs text-muted-foreground"
                                    >
                                        {{ boleto.estado_boleto }}
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    {{ formatearMoneda(boleto.precio) }}
                                    <span
                                        v-if="
                                            Number(
                                                boleto.porcentaje_descuento,
                                            ) > 0
                                        "
                                        class="ml-1 text-xs text-muted-foreground"
                                    >
                                        (-{{
                                            Number(boleto.porcentaje_descuento)
                                        }}
                                        %)
                                    </span>
                                </td>
                            </template>
                        </tr>
                    </tbody>
                </table>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">Pagos</CardTitle>
            </CardHeader>
            <CardContent>
                <p
                    v-if="pagos.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    Aún no se han registrado pagos para esta reserva.
                </p>
                <ul v-else class="divide-y text-sm">
                    <li
                        v-for="pago in pagos"
                        :key="pago.id_pago"
                        class="flex items-center justify-between py-2"
                    >
                        <span>
                            {{ pago.metodo_pago }} ·
                            {{ formatearFechaHora(pago.fecha_pago) }}
                        </span>
                        <span class="flex items-center gap-3">
                            <Badge variant="secondary">{{
                                pago.estado_pago
                            }}</Badge>
                            <span class="font-medium">{{
                                formatearMoneda(pago.monto)
                            }}</span>
                        </span>
                    </li>
                </ul>
            </CardContent>
        </Card>

        <!-- Diálogo de confirmación para cancelar la reserva -->
        <Dialog v-model:open="dialogoCancelarAbierto">
            <DialogContent>
                <Form
                    v-bind="update.form.patch(reserva.id_reserva)"
                    :options="{ preserveScroll: true }"
                    class="space-y-6"
                    @success="dialogoCancelarAbierto = false"
                    v-slot="{ processing }"
                >
                    <input
                        type="hidden"
                        name="estado_reserva"
                        value="Cancelada"
                    />

                    <DialogHeader class="space-y-3">
                        <DialogTitle>¿Cancelar esta reserva?</DialogTitle>
                        <DialogDescription>
                            Se anularán los boletos de la reserva
                            <span
                                class="font-mono font-semibold text-foreground"
                            >
                                {{ reserva.codigo_reserva }}
                            </span>
                            y se liberarán sus asientos en el viaje.
                        </DialogDescription>
                    </DialogHeader>

                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button type="button" variant="secondary">
                                Volver
                            </Button>
                        </DialogClose>
                        <Button
                            type="submit"
                            variant="destructive"
                            :disabled="processing"
                            data-test="confirmar-cancelar-reserva"
                        >
                            {{
                                processing
                                    ? 'Cancelando...'
                                    : 'Confirmar cancelación'
                            }}
                        </Button>
                    </DialogFooter>
                </Form>
            </DialogContent>
        </Dialog>
    </div>
</template>
