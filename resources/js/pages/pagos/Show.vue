<script setup lang="ts">
import { Form, Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { ArrowLeft, Check, X } from '@lucide/vue';
import { watchEffect } from 'vue';
import {
    index,
    show,
    update,
} from '@/actions/App/Http/Controllers/PagoController';
import { show as mostrarReserva } from '@/actions/App/Http/Controllers/ReservaController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import type { BreadcrumbItem, PagoDetalle } from '@/types';

type Props = {
    pago: PagoDetalle;
    puedeResolver: boolean;
};

const props = defineProps<Props>();

// Actualiza las migas de pan con el identificador del pago actual.
watchEffect(() => {
    setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
        breadcrumbs: [
            { title: 'Pagos', href: index() },
            {
                title: `Pago #${props.pago.id_pago}`,
                href: show(props.pago.id_pago),
            },
        ],
    });
});

// Formatea un valor monetario en dólares estadounidenses.
function formatearMoneda(valor: string): string {
    return new Intl.NumberFormat('es-EC', {
        style: 'currency',
        currency: 'USD',
    }).format(Number.parseFloat(valor));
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
</script>

<template>
    <div
        class="mx-auto flex h-full w-full max-w-3xl flex-1 flex-col gap-6 rounded-xl p-4 md:p-6"
    >
        <Head :title="`Pago #${pago.id_pago}`" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                :title="`Pago #${pago.id_pago}`"
                :description="`Reserva ${pago.reserva?.codigo_reserva ?? ''}`"
            />
            <Button variant="outline" size="sm" as-child>
                <Link :href="index()">
                    <ArrowLeft class="size-4" />
                    <span>Volver al listado</span>
                </Link>
            </Button>
        </div>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">Detalle del pago</CardTitle>
            </CardHeader>
            <CardContent class="grid gap-3 text-sm sm:grid-cols-2">
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Estado</span>
                    <Badge variant="secondary">{{ pago.estado_pago }}</Badge>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Monto</span>
                    <span class="font-semibold">{{
                        formatearMoneda(pago.monto)
                    }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Método</span>
                    <span>{{ pago.metodo_pago }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Referencia</span>
                    <span>{{ pago.referencia_transaccion ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Fecha de pago</span>
                    <span>{{ formatearFechaHora(pago.fecha_pago) }}</span>
                </div>
                <div v-if="pago.usuario" class="flex justify-between">
                    <span class="text-muted-foreground">Registrado por</span>
                    <span>{{ pago.usuario.name }}</span>
                </div>
                <div
                    v-if="pago.reserva"
                    class="flex justify-between sm:col-span-2"
                >
                    <span class="text-muted-foreground">Reserva</span>
                    <Link
                        :href="mostrarReserva(pago.reserva.id_reserva)"
                        class="font-mono underline-offset-4 hover:underline"
                    >
                        {{ pago.reserva.codigo_reserva }}
                    </Link>
                </div>
                <div
                    v-if="pago.reserva?.viaje?.ruta"
                    class="flex justify-between sm:col-span-2"
                >
                    <span class="text-muted-foreground">Viaje</span>
                    <span>
                        {{ pago.reserva.viaje.ruta.estacion_origen }} →
                        {{ pago.reserva.viaje.ruta.estacion_destino }}
                    </span>
                </div>
            </CardContent>
        </Card>

        <Card v-if="puedeResolver">
            <CardHeader>
                <CardTitle class="text-base">Resolver pago pendiente</CardTitle>
            </CardHeader>
            <CardContent class="flex flex-wrap gap-3">
                <Form
                    v-bind="update.form.put(pago.id_pago)"
                    v-slot="{ processing, errors }"
                    :options="{ preserveScroll: true }"
                >
                    <input type="hidden" name="estado_pago" value="Aprobado" />
                    <Button
                        type="submit"
                        :disabled="processing"
                        data-test="aprobar-pago"
                    >
                        <Check class="size-4" />
                        <span>Aprobar</span>
                    </Button>
                    <InputError
                        :message="errors.id_reserva ?? errors.monto"
                    />
                </Form>
                <Form
                    v-bind="update.form.put(pago.id_pago)"
                    v-slot="{ processing }"
                    :options="{ preserveScroll: true }"
                >
                    <input type="hidden" name="estado_pago" value="Rechazado" />
                    <Button
                        type="submit"
                        variant="destructive"
                        :disabled="processing"
                        data-test="rechazar-pago"
                    >
                        <X class="size-4" />
                        <span>Rechazar</span>
                    </Button>
                </Form>
            </CardContent>
        </Card>
    </div>
</template>
