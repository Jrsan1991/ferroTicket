<script setup lang="ts">
import { Link, useForm, usePoll } from '@inertiajs/vue3';
import { computed, onMounted, watch } from 'vue';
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
import { clasesEstadoBoleto, tieneBoletoDigital } from '@/lib/boletos';
import { formatearFechaHora } from '@/lib/compra';
import { formatearMoneda } from '@/lib/vigencia';
import type { DatosFiscales, EstadoCompra } from '@/types';

const props = defineProps<{ compra: EstadoCompra }>();

const form = useForm<{ fiscal: DatosFiscales }>({
    fiscal: {
        ...(props.compra.cobro?.fiscal ?? {
            tipo_identificacion: 'Cedula',
            identificacion: '',
            razon_social: '',
            direccion: '',
        }),
    },
});

const errores = computed(() => form.errors as Record<string, string>);
const consumidorFinal = computed(
    () => form.fiscal.tipo_identificacion === 'ConsumidorFinal',
);

// Si al corregir la orden el total sube, ya no se puede facturar sin identificarse.
watch(
    () => props.compra.cobro?.admite_consumidor_final,
    (admite) => {
        if (admite === false && consumidorFinal.value && props.compra.cobro) {
            form.fiscal = { ...props.compra.cobro.fiscal };
        }
    },
);

const hayContenido = computed(
    () =>
        props.compra.cobro !== null ||
        props.compra.cancelacion !== null ||
        props.compra.boletos.length > 0 ||
        props.compra.factura !== null ||
        props.compra.reembolsos.length > 0,
);

const tituloCancelacion = computed(() => {
    switch (props.compra.cancelacion?.motivo) {
        case 'Vencida':
            return 'El tiempo para pagar esta orden terminó';
        case 'PagoRechazado':
            return 'El banco rechazó el pago';
        default:
            return 'Esta orden fue cancelada';
    }
});

// La pasarela y el SRI responden aparte: se vuelve a preguntar mientras haya algo en curso.
const esperando = computed(
    () =>
        Boolean(props.compra.cobro?.url_continuar) ||
        props.compra.factura?.estado === 'Pendiente',
);

let consultas = 0;
const { start, stop } = usePoll(
    5000,
    {
        onFinish: () => {
            // Tras cinco minutos se deja de insistir: recargar la página vuelve a preguntar.
            if (++consultas >= 60) {
                stop();
            }
        },
    },
    { autoStart: false },
);

onMounted(() =>
    watch(esperando, (activo) => (activo ? start() : stop()), {
        immediate: true,
    }),
);

function pagar(): void {
    const url = props.compra.cobro?.url_iniciar;

    if (url) {
        form.post(url, { preserveScroll: true });
    }
}

const ESTADOS_FACTURA = {
    Pendiente: {
        texto: 'Por autorizar',
        clases: 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300',
    },
    Autorizada: {
        texto: 'Autorizada',
        clases: 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300',
    },
    Rechazada: {
        texto: 'Rechazada',
        clases: 'border-red-200 bg-red-50 text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300',
    },
} as const;

const ESTADOS_REEMBOLSO = {
    Pendiente: 'En trámite',
    Procesado: 'Devuelto',
    Rechazado: 'No aprobada',
} as const;
</script>

<template>
    <div v-if="hayContenido" class="flex flex-col gap-6">
        <div
            v-if="compra.cancelacion"
            role="alert"
            class="space-y-3 rounded-md border border-red-200 bg-red-50 p-4 text-red-800 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-200"
            data-test="aviso-cancelacion"
        >
            <p class="font-semibold">{{ tituloCancelacion }}</p>
            <p class="text-sm">
                Sus asientos volvieron a la venta. Si quieres viajar, elígelos
                de nuevo.
            </p>
            <Button as-child>
                <Link
                    :href="compra.cancelacion.url_nueva_seleccion"
                    data-test="elegir-de-nuevo"
                >
                    Elegir asientos de nuevo
                </Link>
            </Button>
        </div>

        <Card v-if="compra.cobro">
            <CardHeader>
                <CardTitle class="text-base"><h2>Pago en línea</h2></CardTitle>
                <CardDescription v-if="!compra.cobro.motivo">
                    El pago se hace en la pasarela: aquí no se piden ni se
                    guardan los datos de tu tarjeta.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <p
                    v-if="compra.cobro.motivo"
                    class="text-sm text-muted-foreground"
                    data-test="motivo-sin-pago"
                >
                    {{ compra.cobro.motivo }}
                </p>
                <form v-else class="space-y-4" @submit.prevent="pagar">
                    <p
                        v-if="compra.cobro.url_continuar"
                        class="rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200"
                        role="status"
                    >
                        Tienes un pago en curso. Continúa para completarlo.
                    </p>

                    <fieldset class="grid gap-4 sm:grid-cols-2">
                        <legend class="mb-2 text-sm font-medium">
                            Datos para la factura
                        </legend>
                        <div class="grid gap-2">
                            <Label for="fiscal-tipo">Identificación</Label>
                            <Select v-model="form.fiscal.tipo_identificacion">
                                <SelectTrigger
                                    id="fiscal-tipo"
                                    class="w-full"
                                    data-test="fiscal-tipo"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-if="
                                            compra.cobro.admite_consumidor_final
                                        "
                                        value="ConsumidorFinal"
                                    >
                                        Consumidor final
                                    </SelectItem>
                                    <SelectItem value="Cedula">
                                        Cédula
                                    </SelectItem>
                                    <SelectItem value="Ruc">RUC</SelectItem>
                                    <SelectItem value="Pasaporte">
                                        Pasaporte
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError
                                :message="errores['fiscal.tipo_identificacion']"
                            />
                        </div>

                        <template v-if="!consumidorFinal">
                            <div class="grid gap-2">
                                <Label for="fiscal-identificacion">
                                    Número *
                                </Label>
                                <Input
                                    id="fiscal-identificacion"
                                    v-model="form.fiscal.identificacion"
                                    required
                                    maxlength="20"
                                    data-test="fiscal-identificacion"
                                />
                                <InputError
                                    :message="errores['fiscal.identificacion']"
                                />
                            </div>
                            <div class="grid gap-2">
                                <Label for="fiscal-razon">
                                    Nombre o razón social *
                                </Label>
                                <Input
                                    id="fiscal-razon"
                                    v-model="form.fiscal.razon_social"
                                    required
                                    maxlength="300"
                                />
                                <InputError
                                    :message="errores['fiscal.razon_social']"
                                />
                            </div>
                            <div class="grid gap-2">
                                <Label for="fiscal-direccion">Dirección</Label>
                                <Input
                                    id="fiscal-direccion"
                                    v-model="form.fiscal.direccion"
                                    maxlength="300"
                                />
                                <InputError
                                    :message="errores['fiscal.direccion']"
                                />
                            </div>
                        </template>
                    </fieldset>

                    <InputError :message="errores.cobro" />

                    <Button
                        type="submit"
                        class="w-full sm:w-auto"
                        :disabled="form.processing"
                        data-test="pagar-en-linea"
                    >
                        {{
                            compra.cobro.url_continuar
                                ? 'Continuar el pago'
                                : `Pagar ${formatearMoneda(compra.cobro.monto)}`
                        }}
                    </Button>
                </form>
            </CardContent>
        </Card>

        <Card v-if="compra.boletos.length > 0">
            <CardHeader>
                <CardTitle class="text-base"><h2>Boletos</h2></CardTitle>
                <CardDescription>
                    Presenta el código QR al abordar, en el teléfono o impreso.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <ul class="divide-y">
                    <li
                        v-for="boleto in compra.boletos"
                        :key="boleto.id_boleto"
                        class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm"
                    >
                        <div>
                            <p class="font-medium">{{ boleto.pasajero }}</p>
                            <p class="text-muted-foreground">
                                <template v-if="boleto.asiento !== null">
                                    Vagón {{ boleto.vagon }}, asiento
                                    {{ boleto.asiento }} ·
                                </template>
                                <span class="font-mono text-xs">
                                    {{ boleto.codigo_boleto }}
                                </span>
                            </p>
                            <p
                                v-if="boleto.nueva_salida"
                                class="font-medium text-amber-700 dark:text-amber-300"
                            >
                                Cambiado a la salida del
                                {{ formatearFechaHora(boleto.nueva_salida) }}
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <Badge
                                variant="outline"
                                :class="
                                    clasesEstadoBoleto(boleto.estado_boleto)
                                "
                            >
                                {{ boleto.estado_boleto }}
                            </Badge>
                            <template
                                v-if="tieneBoletoDigital(boleto.estado_boleto)"
                            >
                                <Button
                                    v-if="boleto.url_digital"
                                    variant="outline"
                                    size="sm"
                                    as-child
                                >
                                    <Link
                                        :href="boleto.url_digital"
                                        data-test="ver-qr"
                                    >
                                        Ver QR
                                    </Link>
                                </Button>
                                <Button
                                    v-if="boleto.url_pdf"
                                    variant="outline"
                                    size="sm"
                                    as-child
                                >
                                    <a :href="boleto.url_pdf" download>PDF</a>
                                </Button>
                            </template>
                        </div>
                    </li>
                </ul>
            </CardContent>
        </Card>

        <Card v-if="compra.factura">
            <CardHeader
                class="flex flex-row flex-wrap items-start justify-between gap-3"
            >
                <div class="space-y-1.5">
                    <CardTitle class="text-base">
                        <h2>Factura {{ compra.factura.numero }}</h2>
                    </CardTitle>
                    <CardDescription v-if="compra.factura.simulada">
                        Entorno de pruebas: este comprobante no tiene validez
                        tributaria.
                    </CardDescription>
                </div>
                <Badge
                    variant="outline"
                    :class="ESTADOS_FACTURA[compra.factura.estado].clases"
                    data-test="estado-factura"
                >
                    {{ ESTADOS_FACTURA[compra.factura.estado].texto }}
                </Badge>
            </CardHeader>
            <CardContent class="space-y-3 text-sm">
                <p>
                    <span class="text-muted-foreground">Clave de acceso:</span>
                    <span class="block font-mono text-xs break-all">
                        {{ compra.factura.clave_acceso }}
                    </span>
                </p>
                <p
                    v-if="compra.factura.estado === 'Pendiente'"
                    class="text-muted-foreground"
                    role="status"
                >
                    Se enviará al SRI hasta que la autorice; no tienes que hacer
                    nada.
                </p>
                <p
                    v-else-if="compra.factura.estado === 'Rechazada'"
                    class="text-muted-foreground"
                >
                    El SRI no la autorizó. El equipo de cobros la revisará.
                </p>
                <div
                    v-if="compra.factura.url_ride || compra.factura.url_xml"
                    class="flex flex-wrap gap-2"
                >
                    <Button
                        v-if="compra.factura.url_ride"
                        variant="outline"
                        size="sm"
                        as-child
                    >
                        <a :href="compra.factura.url_ride" download>
                            Descargar RIDE (PDF)
                        </a>
                    </Button>
                    <Button
                        v-if="compra.factura.url_xml"
                        variant="outline"
                        size="sm"
                        as-child
                    >
                        <a :href="compra.factura.url_xml" download>
                            Descargar XML
                        </a>
                    </Button>
                </div>
            </CardContent>
        </Card>

        <Card v-if="compra.reembolsos.length > 0">
            <CardHeader>
                <CardTitle class="text-base"><h2>Devoluciones</h2></CardTitle>
            </CardHeader>
            <CardContent>
                <ul class="divide-y text-sm">
                    <li
                        v-for="reembolso in compra.reembolsos"
                        :key="reembolso.id_reembolso"
                        class="flex items-center justify-between py-2"
                    >
                        <span>{{ formatearMoneda(reembolso.monto) }}</span>
                        <Badge variant="secondary">
                            {{ ESTADOS_REEMBOLSO[reembolso.estado] }}
                        </Badge>
                    </li>
                </ul>
            </CardContent>
        </Card>
    </div>
</template>
