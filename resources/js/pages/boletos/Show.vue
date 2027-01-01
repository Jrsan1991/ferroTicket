<script setup lang="ts">
import { Form, Head, Link, setLayoutProps } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Ban,
    Calendar,
    CalendarClock,
    CheckCircle2,
    Clock,
    CreditCard,
    History,
    MapPin,
    Printer,
    QrCode,
    ShieldCheck,
    Ticket,
    TrainFront,
    User,
    XCircle,
} from '@lucide/vue';
import { computed, ref, watchEffect } from 'vue';
import {
    index,
    show,
    update,
} from '@/actions/App/Http/Controllers/BoletoController';
import {
    pdf as boletoPdf,
    show as boletoDigital,
} from '@/actions/App/Http/Controllers/BoletoDigitalController';
import { store as cambiarFecha } from '@/actions/App/Http/Controllers/CambioBoletoController';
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
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { clasesEstadoBoleto, tieneBoletoDigital } from '@/lib/boletos';
import { etiquetaCategoria } from '@/lib/compra';
import type { Boleto, BreadcrumbItem } from '@/types';

type SalidaParaCambio = {
    id_viaje: number;
    fecha_hora_salida: string;
    libres: number;
    motivo: string | null;
};

type Cambio = {
    id_cambio: number;
    tipo: 'Reprogramacion' | 'Anulacion';
    motivo: string;
    fecha_cambio: string;
    codigo_anterior: string;
    codigo_nuevo: string | null;
    id_boleto_anterior: number;
    id_boleto_nuevo: number | null;
    salida_anterior: string | null;
    salida_nueva: string | null;
    asiento_anterior: string | null;
    asiento_nuevo: string | null;
    operador: string | null;
};

type Props = {
    boleto: Boleto;
    puedeAnular: boolean;
    puedeReprogramar: boolean;
    salidas: SalidaParaCambio[];
    cambios: Cambio[];
};

const props = defineProps<Props>();

const dialogoAnularAbierto = ref(false);
const dialogoCambioAbierto = ref(false);
const salidaElegida = ref<number | null>(null);
const hayDondeCambiar = computed(() =>
    props.salidas.some((salida) => salida.motivo === null),
);

// Actualiza dinámicamente las migas de pan del layout con el código del boleto actual.
watchEffect(() => {
    setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
        breadcrumbs: [
            {
                title: 'Boletos',
                href: index(),
            },
            {
                title: props.boleto.codigo_boleto,
                href: show(props.boleto.id_boleto),
            },
        ],
    });
});

// El viaje del boleto, que al reprogramar deja de ser el de la reserva.
const viaje = computed(() => props.boleto.viaje ?? props.boleto.reserva?.viaje);
const ruta = computed(() => viaje.value?.ruta);

// Paradas entre el origen y el destino, en su orden de recorrido.
const paradasIntermedias = computed(() =>
    (ruta.value?.paradas ?? [])
        .slice(1, -1)
        .map((parada) => parada.nombre)
        .join(', '),
);
const validaciones = computed(() => props.boleto.validaciones ?? []);
const claseAreaTexto =
    'w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50';

// El estado solo no basta: un viaje cancelado o pasado también invalida el boleto.
const estaVigente = computed(
    () =>
        props.boleto.vigencia?.vigente ??
        props.boleto.estado_boleto === 'Emitido',
);

// Formatea un valor numérico como moneda USD.
function formatearMoneda(valor: string | undefined): string {
    if (!valor) {
        return '$0.00';
    }

    const numero = Number.parseFloat(valor);

    if (Number.isNaN(numero)) {
        return `$${valor}`;
    }

    return new Intl.NumberFormat('es-EC', {
        style: 'currency',
        currency: 'USD',
    }).format(numero);
}

// Formatea una fecha y hora ISO en español.
function formatearFechaHora(
    fecha: string | null | undefined,
    textoAlternativo = 'No registrada',
): string {
    if (!fecha) {
        return textoAlternativo;
    }

    return new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(fecha));
}

// Formatea únicamente la fecha (sin hora) en español.
function formatearSoloFecha(
    fecha: string | null | undefined,
    textoAlternativo = 'No registrada',
): string {
    if (!fecha) {
        return textoAlternativo;
    }

    return new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'long',
    }).format(new Date(fecha));
}

// Abre el cuadro de impresión del navegador para imprimir o guardar el boleto en PDF.
function imprimirBoleto(): void {
    window.print();
}
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
        <Head :title="`Boleto ${boleto.codigo_boleto}`" />

        <!-- Barra superior de navegación y acciones -->
        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center print:hidden"
        >
            <div class="flex items-center gap-3">
                <Button variant="outline" size="sm" as-child>
                    <Link :href="index()">
                        <ArrowLeft class="size-4" />
                        <span>Volver a boletos</span>
                    </Link>
                </Button>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Button variant="outline" size="sm" @click="imprimirBoleto">
                    <Printer class="size-4" />
                    <span>Imprimir boleto</span>
                </Button>

                <Dialog
                    v-if="puedeReprogramar"
                    v-model:open="dialogoCambioAbierto"
                >
                    <DialogTrigger as-child>
                        <Button
                            variant="outline"
                            size="sm"
                            data-test="abrir-cambio-boleto"
                        >
                            <CalendarClock class="size-4" />
                            <span>Cambiar fecha</span>
                        </Button>
                    </DialogTrigger>
                    <DialogContent class="max-h-[90vh] overflow-y-auto">
                        <Form
                            v-bind="cambiarFecha.form(boleto.id_boleto)"
                            class="space-y-5"
                            @success="() => (dialogoCambioAbierto = false)"
                            v-slot="{ errors, processing }"
                        >
                            <DialogHeader class="space-y-2">
                                <DialogTitle>Cambiar de fecha</DialogTitle>
                                <DialogDescription>
                                    El boleto actual y su QR quedan sin validez
                                    y se emite uno nuevo. Solo se admiten
                                    salidas de la misma ruta.
                                </DialogDescription>
                            </DialogHeader>

                            <fieldset class="space-y-2">
                                <legend class="text-sm font-medium">
                                    Nueva salida
                                </legend>
                                <p
                                    v-if="salidas.length === 0"
                                    class="rounded-md border border-dashed p-3 text-sm text-muted-foreground"
                                >
                                    No hay otras salidas programadas en esta
                                    ruta.
                                </p>
                                <div
                                    v-else
                                    class="max-h-56 divide-y overflow-y-auto rounded-md border"
                                >
                                    <label
                                        v-for="salida in salidas"
                                        :key="salida.id_viaje"
                                        class="flex items-start gap-3 px-3 py-2 text-sm"
                                        :class="
                                            salida.motivo
                                                ? 'text-muted-foreground'
                                                : 'cursor-pointer hover:bg-muted/40'
                                        "
                                    >
                                        <input
                                            v-model="salidaElegida"
                                            type="radio"
                                            name="id_viaje"
                                            class="mt-1"
                                            required
                                            :value="salida.id_viaje"
                                            :disabled="salida.motivo !== null"
                                        />
                                        <span>
                                            <span class="block font-medium">
                                                {{
                                                    formatearFechaHora(
                                                        salida.fecha_hora_salida,
                                                    )
                                                }}
                                            </span>
                                            <span class="block text-xs">
                                                {{
                                                    salida.motivo ??
                                                    `${salida.libres} asientos libres`
                                                }}
                                            </span>
                                        </span>
                                    </label>
                                </div>
                                <InputError :message="errors.id_viaje" />
                                <InputError :message="errors.boleto" />
                                <InputError :message="errors.asientos" />
                                <InputError :message="errors.pasajeros" />
                            </fieldset>

                            <div class="grid gap-2">
                                <Label for="motivo-cambio"
                                    >Motivo del cambio *</Label
                                >
                                <textarea
                                    id="motivo-cambio"
                                    name="motivo"
                                    required
                                    minlength="5"
                                    maxlength="255"
                                    rows="3"
                                    :class="claseAreaTexto"
                                />
                                <InputError :message="errors.motivo" />
                            </div>

                            <DialogFooter class="gap-2">
                                <DialogClose as-child>
                                    <Button type="button" variant="secondary">
                                        Cancelar
                                    </Button>
                                </DialogClose>
                                <Button
                                    type="submit"
                                    :disabled="processing || !hayDondeCambiar"
                                    data-test="confirmar-cambio-boleto"
                                >
                                    {{
                                        processing
                                            ? 'Cambiando...'
                                            : 'Cambiar y emitir nuevo QR'
                                    }}
                                </Button>
                            </DialogFooter>
                        </Form>
                    </DialogContent>
                </Dialog>

                <Dialog v-if="puedeAnular" v-model:open="dialogoAnularAbierto">
                    <DialogTrigger as-child>
                        <Button
                            variant="destructive"
                            size="sm"
                            data-test="abrir-anular-boleto"
                        >
                            <Ban class="size-4" />
                            <span>Anular boleto</span>
                        </Button>
                    </DialogTrigger>
                    <DialogContent>
                        <Form
                            v-bind="update.form.patch(boleto.id_boleto)"
                            :options="{ preserveScroll: true }"
                            class="space-y-6"
                            @success="() => (dialogoAnularAbierto = false)"
                            v-slot="{ errors, processing }"
                        >
                            <input
                                type="hidden"
                                name="estado_boleto"
                                value="Anulado"
                            />

                            <DialogHeader class="space-y-3">
                                <DialogTitle
                                    >¿Confirmas la anulación del
                                    boleto?</DialogTitle
                                >
                                <DialogDescription>
                                    El boleto
                                    <span
                                        class="font-mono font-semibold text-foreground"
                                    >
                                        {{ boleto.codigo_boleto }}
                                    </span>
                                    pasará a estado <strong>Anulado</strong>,
                                    liberando su asiento en el viaje y dejando
                                    constancia en la bitácora de auditoría. Esta
                                    acción no se puede deshacer.
                                </DialogDescription>
                            </DialogHeader>

                            <div class="grid gap-2">
                                <Label for="motivo-anulacion"
                                    >Motivo de la anulación *</Label
                                >
                                <textarea
                                    id="motivo-anulacion"
                                    name="motivo"
                                    required
                                    minlength="5"
                                    maxlength="255"
                                    rows="3"
                                    :class="claseAreaTexto"
                                />
                                <InputError :message="errors.motivo" />
                            </div>

                            <DialogFooter class="gap-2">
                                <DialogClose as-child>
                                    <Button type="button" variant="secondary">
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
        </div>

        <!-- Tarjeta principal con diseño de boleto ferroviario -->
        <Card class="overflow-hidden py-0">
            <div
                class="flex flex-col justify-between gap-4 border-b bg-muted/40 px-6 py-5 sm:flex-row sm:items-center"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="flex size-10 items-center justify-center rounded-lg bg-primary text-primary-foreground"
                    >
                        <TrainFront class="size-5" />
                    </div>
                    <div>
                        <p
                            class="text-xs font-medium tracking-wider text-muted-foreground uppercase"
                        >
                            Boleto Ferroviario · FerroTicket
                        </p>
                        <h1 class="font-mono text-lg font-bold text-foreground">
                            {{ boleto.codigo_boleto }}
                        </h1>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Badge
                        variant="outline"
                        class="px-3 py-1 text-xs font-semibold"
                        :class="clasesEstadoBoleto(boleto.estado_boleto)"
                    >
                        {{ boleto.estado_boleto }}
                    </Badge>

                    <Badge
                        v-if="estaVigente"
                        variant="secondary"
                        class="gap-1 px-2.5 py-1 text-xs"
                    >
                        <CheckCircle2
                            class="size-3.5 text-emerald-600 dark:text-emerald-400"
                        />
                        <span>Apto para abordar</span>
                    </Badge>
                </div>
            </div>

            <CardContent class="grid gap-6 p-6 lg:grid-cols-3">
                <!-- Columna izquierda: Itinerario y viaje -->
                <div class="space-y-6 lg:col-span-2">
                    <div v-if="ruta" class="space-y-4">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-xs text-muted-foreground">
                                    Ruta ferroviaria
                                </p>
                                <p class="font-semibold text-foreground">
                                    {{ ruta.nombre }}
                                    <span
                                        class="ml-1 font-mono text-xs text-muted-foreground"
                                    >
                                        ({{ ruta.codigo_ruta }})
                                    </span>
                                </p>
                            </div>
                            <span class="text-xs text-muted-foreground">
                                {{ ruta.distancia_km }} km
                            </span>
                        </div>

                        <div
                            class="grid gap-4 rounded-xl border bg-muted/20 p-4 sm:grid-cols-2"
                        >
                            <div class="space-y-1">
                                <div
                                    class="flex items-center gap-1.5 text-xs text-muted-foreground"
                                >
                                    <MapPin class="size-3.5" />
                                    <span>Estación de origen</span>
                                </div>
                                <p class="text-base font-semibold">
                                    {{ ruta.estacion_origen }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    Salida:
                                    {{
                                        formatearFechaHora(
                                            viaje?.fecha_hora_salida,
                                        )
                                    }}
                                </p>
                            </div>

                            <div class="space-y-1">
                                <div
                                    class="flex items-center gap-1.5 text-xs text-muted-foreground"
                                >
                                    <MapPin class="size-3.5" />
                                    <span>Estación de destino</span>
                                </div>
                                <p class="text-base font-semibold">
                                    {{ ruta.estacion_destino }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    Llegada estimada:
                                    {{
                                        formatearFechaHora(
                                            viaje?.fecha_hora_llegada,
                                            'Por confirmar',
                                        )
                                    }}
                                </p>
                            </div>
                        </div>

                        <p
                            v-if="paradasIntermedias"
                            class="text-xs text-muted-foreground"
                        >
                            <strong class="text-foreground"
                                >Paradas intermedias:</strong
                            >
                            {{ paradasIntermedias }}
                        </p>
                    </div>

                    <div
                        v-else
                        class="rounded-xl border border-dashed p-4 text-sm text-muted-foreground"
                    >
                        No hay información de itinerario asociada a este boleto.
                    </div>

                    <Separator />

                    <!-- Resumen económico y fechas del boleto -->
                    <div class="grid gap-4 sm:grid-cols-3">
                        <div class="space-y-1">
                            <p
                                class="flex items-center gap-1.5 text-xs text-muted-foreground"
                            >
                                <CreditCard class="size-3.5" />
                                <span>Precio del boleto</span>
                            </p>
                            <p class="text-lg font-bold text-foreground">
                                {{ formatearMoneda(boleto.precio) }}
                            </p>
                            <p
                                v-if="boleto.asiento"
                                class="text-sm font-medium text-foreground"
                                data-test="asiento-boleto"
                            >
                                Vagón {{ boleto.asiento.vagon?.numero }},
                                asiento {{ boleto.asiento.numero }}
                            </p>
                            <p
                                v-if="Number(boleto.porcentaje_descuento) > 0"
                                class="text-xs text-muted-foreground"
                            >
                                Incluye
                                {{ Number(boleto.porcentaje_descuento) }} % de
                                descuento de ley
                            </p>
                        </div>

                        <div class="space-y-1">
                            <p
                                class="flex items-center gap-1.5 text-xs text-muted-foreground"
                            >
                                <Calendar class="size-3.5" />
                                <span>Fecha de emisión</span>
                            </p>
                            <p class="text-sm font-medium text-foreground">
                                {{
                                    formatearFechaHora(
                                        boleto.fecha_emision,
                                        'Pendiente de emisión',
                                    )
                                }}
                            </p>
                        </div>

                        <div class="space-y-1">
                            <p
                                class="flex items-center gap-1.5 text-xs text-muted-foreground"
                            >
                                <Clock class="size-3.5" />
                                <span>Estado del viaje</span>
                            </p>
                            <p class="text-sm font-medium text-foreground">
                                {{ viaje?.estado_viaje ?? 'No disponible' }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Columna derecha: Talón de control / código de validación -->
                <div
                    class="flex flex-col items-center justify-between gap-4 rounded-xl border border-dashed bg-muted/20 p-5 text-center"
                >
                    <div class="space-y-1">
                        <p
                            class="text-xs font-medium tracking-wider text-muted-foreground uppercase"
                        >
                            Código de control de abordaje
                        </p>
                        <p class="text-xs text-muted-foreground">
                            Presenta este código al personal en estación
                        </p>
                    </div>

                    <div
                        class="flex size-28 items-center justify-center rounded-xl border bg-background shadow-xs"
                    >
                        <QrCode class="size-16 text-foreground" />
                    </div>

                    <div
                        v-if="tieneBoletoDigital(boleto.estado_boleto)"
                        class="flex flex-wrap justify-center gap-2 print:hidden"
                    >
                        <Button size="sm" as-child>
                            <Link
                                :href="boletoDigital(boleto.id_boleto)"
                                data-test="ver-qr"
                            >
                                Ver código QR
                            </Link>
                        </Button>
                        <Button variant="outline" size="sm" as-child>
                            <a
                                :href="boletoPdf.url(boleto.id_boleto)"
                                download
                                data-test="descargar-pdf"
                            >
                                Descargar PDF
                            </a>
                        </Button>
                    </div>

                    <div class="space-y-1">
                        <p
                            class="font-mono text-xs font-semibold break-all text-foreground"
                        >
                            {{ boleto.codigo_boleto }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ boleto.vigencia?.mensaje }}
                        </p>
                    </div>
                </div>
            </CardContent>
        </Card>

        <!-- Cuadrícula inferior: Pasajero, Reserva/Tarifa y Validaciones -->
        <div class="grid gap-6 lg:grid-cols-2">
            <!-- Datos del pasajero titular -->
            <Card>
                <CardHeader>
                    <div class="flex items-center gap-2">
                        <User class="size-4 text-muted-foreground" />
                        <CardTitle class="text-base"
                            >Pasajero titular</CardTitle
                        >
                    </div>
                    <CardDescription>
                        Datos personales registrados para este asiento
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <dl
                        v-if="boleto.pasajero"
                        class="grid gap-4 text-sm sm:grid-cols-2"
                    >
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Nombre completo
                            </dt>
                            <dd class="mt-0.5 font-medium text-foreground">
                                {{ boleto.pasajero.nombre }}
                                {{ boleto.pasajero.apellido }}
                            </dd>
                        </div>

                        <div>
                            <dt class="text-xs text-muted-foreground">
                                {{
                                    boleto.pasajero.tipo_documento ===
                                    'Pasaporte'
                                        ? 'Pasaporte'
                                        : 'Cédula'
                                }}
                            </dt>
                            <dd
                                class="mt-0.5 font-mono font-medium text-foreground"
                            >
                                {{ boleto.pasajero.identificacion }}
                            </dd>
                        </div>

                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Tipo de pasajero
                            </dt>
                            <dd class="mt-0.5 font-medium text-foreground">
                                {{
                                    etiquetaCategoria(
                                        boleto.pasajero.tipo_pasajero,
                                    )
                                }}
                            </dd>
                        </div>

                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Fecha de nacimiento
                            </dt>
                            <dd class="mt-0.5 font-medium text-foreground">
                                {{
                                    formatearSoloFecha(
                                        boleto.pasajero.fecha_nacimiento,
                                    )
                                }}
                            </dd>
                        </div>
                    </dl>
                    <p v-else class="text-sm text-muted-foreground">
                        No se encontraron datos del pasajero asociado.
                    </p>
                </CardContent>
            </Card>

            <!-- Datos de la reserva y tarifa aplicada -->
            <Card>
                <CardHeader>
                    <div class="flex items-center gap-2">
                        <Ticket class="size-4 text-muted-foreground" />
                        <CardTitle class="text-base"
                            >Reserva y tarifa aplicada</CardTitle
                        >
                    </div>
                    <CardDescription>
                        Información comercial de la compra original
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <dl class="grid gap-4 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Código de reserva
                            </dt>
                            <dd
                                class="mt-0.5 font-mono font-medium text-foreground"
                            >
                                {{
                                    boleto.reserva?.codigo_reserva ??
                                    'No disponible'
                                }}
                            </dd>
                        </div>

                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Estado de la reserva
                            </dt>
                            <dd class="mt-0.5 font-medium text-foreground">
                                {{
                                    boleto.reserva?.estado_reserva ??
                                    'No disponible'
                                }}
                            </dd>
                        </div>

                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Categoría tarifaria
                            </dt>
                            <dd class="mt-0.5 font-medium text-foreground">
                                {{
                                    etiquetaCategoria(
                                        boleto.tarifa?.tipo_pasajero ??
                                            boleto.pasajero?.tipo_pasajero ??
                                            'Estándar',
                                    )
                                }}
                            </dd>
                        </div>

                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Monto total de la reserva
                            </dt>
                            <dd class="mt-0.5 font-medium text-foreground">
                                {{
                                    boleto.reserva
                                        ? formatearMoneda(
                                              boleto.reserva.monto_total,
                                          )
                                        : 'No disponible'
                                }}
                                <span
                                    v-if="boleto.reserva"
                                    class="text-xs text-muted-foreground"
                                >
                                    ({{ boleto.reserva.cantidad_pasajeros }}
                                    {{
                                        boleto.reserva.cantidad_pasajeros === 1
                                            ? 'pasajero'
                                            : 'pasajeros'
                                    }})
                                </span>
                            </dd>
                        </div>
                    </dl>
                </CardContent>
            </Card>
        </div>

        <!-- Reprogramaciones y anulaciones de este boleto -->
        <Card v-if="cambios.length > 0" data-test="historial-cambios">
            <CardHeader>
                <div class="flex items-center gap-2">
                    <History class="size-4 text-muted-foreground" />
                    <CardTitle class="text-base"
                        >Historial de cambios</CardTitle
                    >
                </div>
                <CardDescription>
                    Qué código QR dejó de valer, cuál lo reemplazó y por qué
                </CardDescription>
            </CardHeader>
            <CardContent>
                <ol class="divide-y">
                    <li
                        v-for="cambio in cambios"
                        :key="cambio.id_cambio"
                        class="space-y-1 py-3 text-sm first:pt-0 last:pb-0"
                    >
                        <p class="font-medium">
                            {{
                                cambio.tipo === 'Anulacion'
                                    ? 'Anulación'
                                    : 'Cambio de fecha'
                            }}
                            · {{ formatearFechaHora(cambio.fecha_cambio) }}
                        </p>
                        <p class="text-muted-foreground">
                            Sin validez:
                            <Link
                                :href="show(cambio.id_boleto_anterior)"
                                class="font-mono text-xs underline"
                                >{{ cambio.codigo_anterior }}</Link
                            >
                            <template v-if="cambio.salida_anterior">
                                ({{ formatearFechaHora(cambio.salida_anterior)
                                }}<template v-if="cambio.asiento_anterior"
                                    >, {{ cambio.asiento_anterior }}</template
                                >)
                            </template>
                        </p>
                        <p
                            v-if="cambio.id_boleto_nuevo"
                            class="text-muted-foreground"
                        >
                            Reemplazado por:
                            <Link
                                :href="show(cambio.id_boleto_nuevo)"
                                class="font-mono text-xs underline"
                                >{{ cambio.codigo_nuevo }}</Link
                            >
                            <template v-if="cambio.salida_nueva">
                                ({{ formatearFechaHora(cambio.salida_nueva)
                                }}<template v-if="cambio.asiento_nuevo"
                                    >, {{ cambio.asiento_nuevo }}</template
                                >)
                            </template>
                        </p>
                        <p>Motivo: {{ cambio.motivo }}</p>
                        <p
                            v-if="cambio.operador"
                            class="text-xs text-muted-foreground"
                        >
                            Registrado por {{ cambio.operador }}
                        </p>
                    </li>
                </ol>
            </CardContent>
        </Card>

        <!-- Historial de validaciones de abordaje -->
        <Card>
            <CardHeader>
                <div class="flex items-center gap-2">
                    <ShieldCheck class="size-4 text-muted-foreground" />
                    <CardTitle class="text-base"
                        >Validaciones de abordaje</CardTitle
                    >
                </div>
                <CardDescription>
                    Registro de controles efectuados sobre este boleto en
                    estación
                </CardDescription>
            </CardHeader>
            <CardContent>
                <div
                    v-if="validaciones.length === 0"
                    class="rounded-lg border border-dashed px-4 py-8 text-center text-sm text-muted-foreground"
                >
                    Este boleto aún no registra validaciones de abordaje.
                </div>

                <div v-else class="divide-y">
                    <div
                        v-for="validacion in validaciones"
                        :key="validacion.id_validacion"
                        class="flex flex-col justify-between gap-2 py-3.5 first:pt-0 last:pb-0 sm:flex-row sm:items-center"
                    >
                        <div class="space-y-1">
                            <div class="flex items-center gap-2">
                                <CheckCircle2
                                    v-if="validacion.resultado === 'Aprobado'"
                                    class="size-4 text-emerald-600 dark:text-emerald-400"
                                />
                                <XCircle
                                    v-else
                                    class="size-4 text-red-600 dark:text-red-400"
                                />
                                <span class="text-sm font-medium">
                                    {{ validacion.resultado }} · Estación
                                    {{ validacion.estacion }}
                                </span>
                            </div>

                            <p
                                v-if="validacion.observacion"
                                class="text-xs text-muted-foreground"
                            >
                                Observación: {{ validacion.observacion }}
                            </p>

                            <p
                                v-if="validacion.usuario"
                                class="text-xs text-muted-foreground"
                            >
                                Verificado por:
                                {{ validacion.usuario.name }}
                            </p>
                        </div>

                        <span
                            class="text-xs whitespace-nowrap text-muted-foreground"
                        >
                            {{
                                formatearFechaHora(
                                    validacion.fecha_hora_validacion,
                                )
                            }}
                        </span>
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
