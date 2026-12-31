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
import { respaldo } from '@/actions/App/Http/Controllers/PasajeroController';
import { actualizarPasajeros } from '@/actions/App/Http/Controllers/ReservaController';
import EditorPasajeros from '@/components/compra/EditorPasajeros.vue';
import ResumenImportes from '@/components/compra/ResumenImportes.vue';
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
import {
    clasesEstadoReserva,
    etiquetaCategoria,
    etiquetaDocumento,
} from '@/lib/compra';
import type {
    BreadcrumbItem,
    Importes,
    PasajeroFormulario,
    PasajeroResumen,
    Reserva,
    TarifaCategoria,
} from '@/types';

type Props = {
    reserva: Reserva;
    puedeCancelar: boolean;
    puedeCorregir: boolean;
    tarifas: TarifaCategoria[];
    categoriasConRespaldo: string[];
};

const props = defineProps<Props>();

const dialogoCancelarAbierto = ref(false);
const editando = ref(false);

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

function boletoDe(pasajero: PasajeroResumen) {
    return boletos.value.find(
        (boleto) => boleto.id_pasajero === pasajero.id_pasajero,
    );
}

function asientoDe(pasajero: PasajeroResumen): string {
    const asiento = boletoDe(pasajero)?.asiento;

    return asiento
        ? `Vagón ${asiento.vagon?.numero}, asiento ${asiento.numero}`
        : 'Sin asiento';
}

const asientos = computed(() =>
    Object.fromEntries(
        pasajeros.value.map((pasajero) => [
            pasajero.id_pasajero,
            asientoDe(pasajero),
        ]),
    ),
);

const pasajerosEditables = computed<PasajeroFormulario[]>(() =>
    pasajeros.value.map((pasajero) => ({
        id_pasajero: pasajero.id_pasajero,
        tipo_documento: pasajero.tipo_documento ?? 'Cedula',
        identificacion: pasajero.identificacion,
        nombre: pasajero.nombre,
        apellido: pasajero.apellido,
        fecha_nacimiento: pasajero.fecha_nacimiento?.slice(0, 10) ?? '',
        tipo_pasajero: pasajero.tipo_pasajero,
        respaldo: null,
        tiene_respaldo: pasajero.tiene_respaldo,
    })),
);

const importes = computed<Importes | null>(() =>
    props.reserva.subtotal === undefined
        ? null
        : {
              subtotal: props.reserva.subtotal,
              total_descuento: props.reserva.total_descuento ?? '0.00',
              porcentaje_impuesto: props.reserva.porcentaje_impuesto ?? '0.00',
              monto_impuesto: props.reserva.monto_impuesto ?? '0.00',
              monto_total: props.reserva.monto_total,
          },
);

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
                            :class="clasesEstadoReserva(reserva.estado_reserva)"
                        >
                            {{ reserva.estado_reserva }}
                        </Badge>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-muted-foreground">Pasajeros</span>
                        <span>{{ reserva.cantidad_pasajeros }}</span>
                    </div>
                    <div
                        v-if="reserva.usuario || reserva.nombre_contacto"
                        class="flex items-center justify-between gap-3"
                    >
                        <span class="text-muted-foreground">Titular</span>
                        <span class="text-right">
                            {{
                                reserva.usuario?.name ?? reserva.nombre_contacto
                            }}
                            <span
                                v-if="!reserva.usuario"
                                class="block text-xs text-muted-foreground"
                            >
                                Sin cuenta
                                <template v-if="reserva.correo_contacto">
                                    · {{ reserva.correo_contacto }}
                                </template>
                            </span>
                        </span>
                    </div>
                    <div
                        v-if="reserva.canal"
                        class="flex items-center justify-between"
                    >
                        <span class="text-muted-foreground">Canal</span>
                        <span>{{ reserva.canal }}</span>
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
                    <ResumenImportes
                        v-if="importes"
                        :importes="importes"
                        class="border-t pt-3"
                    />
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
            <CardHeader
                class="flex flex-row flex-wrap items-start justify-between gap-3"
            >
                <div class="space-y-1.5">
                    <CardTitle class="text-base">Pasajeros y boletos</CardTitle>
                    <CardDescription>
                        Un boleto por pasajero; se emiten al confirmarse el
                        pago.
                    </CardDescription>
                </div>
                <Button
                    v-if="puedeCorregir && !editando"
                    type="button"
                    variant="outline"
                    size="sm"
                    data-test="corregir-pasajeros"
                    @click="editando = true"
                >
                    Corregir pasajeros
                </Button>
            </CardHeader>
            <CardContent v-if="editando && puedeCorregir">
                <EditorPasajeros
                    :url="actualizarPasajeros.url(reserva.id_reserva)"
                    :pasajeros="pasajerosEditables"
                    :asientos="asientos"
                    :tarifas="tarifas"
                    :categorias-con-respaldo="categoriasConRespaldo"
                    @cerrar="editando = false"
                />
            </CardContent>
            <CardContent v-else class="overflow-x-auto p-0">
                <table class="w-full text-left text-sm">
                    <thead
                        class="border-y bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="px-4 py-3">Pasajero</th>
                            <th class="px-4 py-3">Tipo</th>
                            <th class="px-4 py-3">Asiento</th>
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
                                    {{
                                        etiquetaDocumento(
                                            pasajero.tipo_documento ?? 'Cedula',
                                        )
                                    }}
                                    {{ pasajero.identificacion }}
                                </div>
                                <a
                                    v-if="pasajero.tiene_respaldo"
                                    :href="respaldo.url(pasajero.id_pasajero)"
                                    class="text-xs underline underline-offset-4"
                                >
                                    Descargar documento de respaldo
                                </a>
                            </td>
                            <td class="px-4 py-3">
                                {{ etiquetaCategoria(pasajero.tipo_pasajero) }}
                            </td>
                            <td class="px-4 py-3">
                                {{ asientoDe(pasajero) }}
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
