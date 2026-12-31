<script setup lang="ts">
import { Head, Link, router, useForm, usePoll } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import { show as mostrarBoleto } from '@/actions/App/Http/Controllers/BoletoController';
import { pdf as boletoPdf } from '@/actions/App/Http/Controllers/BoletoDigitalController';
import { show as mostrarReserva } from '@/actions/App/Http/Controllers/ReservaController';
import { store } from '@/actions/App/Http/Controllers/VentaController';
import FormularioPasajeros from '@/components/compra/FormularioPasajeros.vue';
import MapaAsientos from '@/components/compra/MapaAsientos.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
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
import { nuevaClave, nuevoPasajero } from '@/lib/compra';
import { formatearMoneda } from '@/lib/vigencia';
import { taquilla } from '@/routes';
import { index as ventasIndex } from '@/routes/ventas';
import type {
    DatosFiscales,
    PasajeroFormulario,
    TarifaCategoria,
    VagonMapa,
} from '@/types';

type ViajeTaquilla = {
    id_viaje: number;
    fecha_hora_salida: string;
    cupos_libres: number;
    ruta: {
        nombre: string;
        estacion_origen: string;
        estacion_destino: string;
    };
};

type VentaRegistrada = {
    id_reserva: number;
    codigo_reserva: string;
    monto_total: string;
    boletos: {
        id_boleto: number;
        codigo_boleto: string;
        vagon: number | null;
        asiento: number | null;
    }[];
};

type Props = {
    viajes: ViajeTaquilla[];
    viajeSeleccionado: number | null;
    vagones: VagonMapa[];
    tarifas: TarifaCategoria[];
    porcentajeImpuesto: number;
    metodosPago: string[];
    caja: string;
    maxPasajeros: number;
    limiteConsumidorFinal: number;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Taquilla', href: taquilla() }],
    },
});

const categoriaInicial = () =>
    props.tarifas.find((tarifa) => tarifa.tipo_pasajero === 'Adulto')
        ?.tipo_pasajero ??
    props.tarifas[0]?.tipo_pasajero ??
    'Adulto';

const form = useForm<{
    id_viaje: number | null;
    pasajeros: PasajeroFormulario[];
    asientos: number[];
    metodo_pago: string;
    referencia_transaccion: string;
    caja: string;
    contacto: { nombre: string; correo: string };
    clave_idempotencia: string;
    fiscal: Omit<DatosFiscales, 'tipo_identificacion'> & {
        tipo_identificacion:
            | DatosFiscales['tipo_identificacion']
            | 'Automatica';
    };
}>({
    id_viaje: props.viajeSeleccionado,
    pasajeros: [nuevoPasajero(categoriaInicial())],
    asientos: [],
    metodo_pago: props.metodosPago[0] ?? 'Efectivo',
    referencia_transaccion: '',
    caja: props.caja,
    contacto: { nombre: '', correo: '' },
    clave_idempotencia: nuevaClave(),
    fiscal: datosDeFacturaVacios(),
});

// Sin datos, la factura sale a consumidor final o al primer pasajero.
function datosDeFacturaVacios() {
    return {
        tipo_identificacion: 'Automatica' as const,
        identificacion: '',
        razon_social: '',
        direccion: '',
    };
}

const conDatosDeFactura = computed(
    () =>
        !['Automatica', 'ConsumidorFinal'].includes(
            form.fiscal.tipo_identificacion,
        ),
);

const errores = computed(() => form.errors as Record<string, string>);
const recibido = ref('');
const ultimaVenta = ref<VentaRegistrada | null>(null);
const comprobante = ref<HTMLElement | null>(null);

function etiquetaViaje(viaje: ViajeTaquilla): string {
    return `${fechaCorta(viaje.fecha_hora_salida)} · ${viaje.ruta.estacion_origen} → ${viaje.ruta.estacion_destino} · ${viaje.cupos_libres} libres`;
}

// El selector no refresca solo el texto elegido cuando cambian los asientos libres.
const etiquetaElegida = computed(() => {
    const viaje = props.viajes.find(
        (item) => item.id_viaje === props.viajeSeleccionado,
    );

    return viaje ? etiquetaViaje(viaje) : '';
});

const viajeElegido = computed({
    get: () =>
        props.viajeSeleccionado === null
            ? undefined
            : String(props.viajeSeleccionado),
    set: (valor) => {
        if (valor) {
            router.get(
                taquilla.url(),
                { viaje: valor },
                {
                    only: ['viajes', 'viajeSeleccionado', 'vagones', 'tarifas'],
                    preserveState: true,
                    preserveScroll: true,
                },
            );
        }
    },
});

// Al cambiar de viaje, la elección de asientos anterior ya no sirve.
watch(
    () => props.viajeSeleccionado,
    (viaje) => {
        form.id_viaje = viaje;
        form.asientos = [];
        form.pasajeros.forEach((pasajero) => {
            if (
                !props.tarifas.some(
                    (tarifa) => tarifa.tipo_pasajero === pasajero.tipo_pasajero,
                )
            ) {
                pasajero.tipo_pasajero = categoriaInicial();
            }
        });
    },
);

// Quita de la elección los asientos que se vendieron o retuvieron por otro canal.
watch(
    () => props.vagones,
    (vagones) => {
        const libres = new Set(
            vagones.flatMap((vagon) =>
                vagon.asientos
                    .filter((asiento) => asiento.estado === 'Libre')
                    .map((asiento) => asiento.id_asiento),
            ),
        );
        form.asientos = form.asientos.filter((id) => libres.has(id));
    },
);

usePoll(10000, { only: ['viajes', 'vagones'] });

const cantidad = computed({
    get: () => form.pasajeros.length,
    set: (valor) => {
        const total = Math.min(
            props.maxPasajeros,
            Math.max(1, Math.trunc(Number(valor)) || 1),
        );
        const pasajeros = form.pasajeros.slice(0, total);

        while (pasajeros.length < total) {
            pasajeros.push(nuevoPasajero(categoriaInicial()));
        }

        form.pasajeros = pasajeros;
        form.asientos = form.asientos.slice(0, total);
    },
});

const eleccionIncompleta = computed(
    () =>
        form.asientos.length > 0 &&
        form.asientos.length < form.pasajeros.length,
);

// Total en centavos, con el mismo cálculo que hace el servidor al registrar la venta.
const totalEnCentavos = computed(() => {
    const neto = form.pasajeros.reduce((suma, pasajero) => {
        const tarifa = props.tarifas.find(
            (item) => item.tipo_pasajero === pasajero.tipo_pasajero,
        );

        return suma + Math.round(Number(tarifa?.precio ?? 0) * 100);
    }, 0);

    return (
        neto +
        Math.floor(
            (neto * Math.round(props.porcentajeImpuesto * 100) + 5000) / 10000,
        )
    );
});

const total = computed(() => (totalEnCentavos.value / 100).toFixed(2));

const admiteConsumidorFinal = computed(
    () => totalEnCentavos.value <= props.limiteConsumidorFinal * 100,
);

watch(admiteConsumidorFinal, (admite) => {
    if (!admite && form.fiscal.tipo_identificacion === 'ConsumidorFinal') {
        form.fiscal.tipo_identificacion = 'Automatica';
    }
});

const cambio = computed(() => {
    const entregado = Math.round(Number(recibido.value) * 100);

    return recibido.value !== '' && entregado >= totalEnCentavos.value
        ? ((entregado - totalEnCentavos.value) / 100).toFixed(2)
        : null;
});

function vender(): void {
    form.transform(({ fiscal, ...datos }) => ({
        ...datos,
        asientos: datos.asientos.length > 0 ? datos.asientos : null,
        referencia_transaccion:
            datos.metodo_pago === 'Efectivo'
                ? null
                : datos.referencia_transaccion,
        ...(fiscal.tipo_identificacion === 'Automatica' ? {} : { fiscal }),
    })).post(store.url(), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: async (pagina) => {
            const venta = (pagina.flash as { venta?: VentaRegistrada }).venta;

            if (venta) {
                ultimaVenta.value = venta;
                form.pasajeros = [nuevoPasajero(categoriaInicial())];
                form.asientos = [];
                form.referencia_transaccion = '';
                form.contacto = { nombre: '', correo: '' };
                form.fiscal = datosDeFacturaVacios();
                form.clave_idempotencia = nuevaClave();
                recibido.value = '';

                // El botón de cobro queda abajo: se lleva a quien vende al comprobante.
                await nextTick();
                comprobante.value?.focus();
            }
        },
        onError: () => router.reload({ only: ['viajes', 'vagones'] }),
    });
}

function fechaCorta(fecha: string): string {
    return new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'America/Guayaquil',
    }).format(new Date(fecha));
}
</script>

<template>
    <div
        class="mx-auto flex h-full w-full max-w-6xl flex-1 flex-col gap-6 rounded-xl p-4 md:p-6"
    >
        <Head title="Taquilla" />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <Heading
                title="Taquilla"
                description="Venta presencial con el mismo inventario de asientos que la web."
            />
            <Button variant="outline" size="sm" as-child>
                <Link :href="ventasIndex()">Ver ventas del día</Link>
            </Button>
        </div>

        <Card v-if="ultimaVenta" data-test="comprobante">
            <CardHeader>
                <CardTitle class="text-base">
                    <h2 ref="comprobante" tabindex="-1">
                        Venta {{ ultimaVenta.codigo_reserva }} ·
                        {{ formatearMoneda(ultimaVenta.monto_total) }}
                    </h2>
                </CardTitle>
                <CardDescription>
                    Boletos emitidos. Ábrelos para mostrarlos o imprimirlos.
                </CardDescription>
            </CardHeader>
            <CardContent class="space-y-3 text-sm">
                <ul class="space-y-1">
                    <li
                        v-for="boleto in ultimaVenta.boletos"
                        :key="boleto.id_boleto"
                    >
                        <Link
                            :href="mostrarBoleto(boleto.id_boleto)"
                            class="font-mono underline underline-offset-4"
                        >
                            {{ boleto.codigo_boleto }}
                        </Link>
                        · Vagón {{ boleto.vagon }}, asiento
                        {{ boleto.asiento }} ·
                        <a
                            :href="boletoPdf.url(boleto.id_boleto)"
                            download
                            class="underline underline-offset-4"
                        >
                            PDF para imprimir
                        </a>
                    </li>
                </ul>
                <Button variant="outline" size="sm" as-child>
                    <Link :href="mostrarReserva(ultimaVenta.id_reserva)">
                        Ver la orden
                    </Link>
                </Button>
            </CardContent>
        </Card>

        <div class="grid max-w-xl gap-2">
            <Label for="taquilla-viaje">Viaje</Label>
            <Select v-model="viajeElegido">
                <SelectTrigger
                    id="taquilla-viaje"
                    class="w-full"
                    data-test="elegir-viaje"
                >
                    <SelectValue placeholder="Elige el viaje">
                        {{ etiquetaElegida || 'Elige el viaje' }}
                    </SelectValue>
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="viaje in viajes"
                        :key="viaje.id_viaje"
                        :value="String(viaje.id_viaje)"
                        :disabled="viaje.cupos_libres === 0"
                    >
                        {{ etiquetaViaje(viaje) }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <p v-if="viajes.length === 0" class="text-sm text-muted-foreground">
                No hay viajes programados a la venta.
            </p>
            <InputError :message="errores.id_viaje" />
        </div>

        <p
            v-if="viajeSeleccionado !== null && tarifas.length === 0"
            class="rounded-md border p-4 text-sm text-muted-foreground"
        >
            La ruta de este viaje no tiene tarifas vigentes: publícalas en
            Tarifas antes de vender.
        </p>

        <form
            v-else-if="viajeSeleccionado !== null"
            class="grid gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]"
            @submit.prevent="vender"
        >
            <div class="space-y-6">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Pasajeros</CardTitle>
                        <CardDescription>
                            Los documentos de los descuentos se revisan en
                            persona.
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <div class="grid max-w-40 gap-2">
                            <Label for="cantidad">Cantidad</Label>
                            <Input
                                id="cantidad"
                                v-model="cantidad"
                                type="number"
                                min="1"
                                :max="maxPasajeros"
                                data-test="cantidad-pasajeros"
                            />
                        </div>
                        <FormularioPasajeros
                            v-model="form.pasajeros"
                            :tarifas="tarifas"
                            :errores="errores"
                        />
                        <InputError :message="errores.pasajeros" />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Asientos</CardTitle>
                        <CardDescription>
                            Opcional: si no eliges, se asignan los primeros
                            libres.
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-3">
                        <MapaAsientos
                            v-model="form.asientos"
                            :vagones="vagones"
                            :maximo="form.pasajeros.length"
                        />
                        <p
                            v-if="eleccionIncompleta"
                            class="text-sm text-amber-700 dark:text-amber-300"
                            role="status"
                        >
                            Elige
                            {{ form.pasajeros.length - form.asientos.length }}
                            más o quita la elección para asignarlos solos.
                        </p>
                        <InputError :message="errores.asientos" />
                    </CardContent>
                </Card>
            </div>

            <Card class="h-fit lg:sticky lg:top-4">
                <CardHeader>
                    <CardTitle class="text-base">Cobro</CardTitle>
                </CardHeader>
                <CardContent class="space-y-4">
                    <p class="flex items-baseline justify-between">
                        <span class="text-muted-foreground">Total</span>
                        <span
                            class="text-2xl font-bold"
                            data-test="total-venta"
                        >
                            {{ formatearMoneda(total) }}
                        </span>
                    </p>

                    <div class="grid gap-2">
                        <Label for="metodo">Método de pago</Label>
                        <Select v-model="form.metodo_pago">
                            <SelectTrigger
                                id="metodo"
                                class="w-full"
                                data-test="metodo-pago"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="metodo in metodosPago"
                                    :key="metodo"
                                    :value="metodo"
                                >
                                    {{ metodo }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="errores.metodo_pago" />
                    </div>

                    <template v-if="form.metodo_pago === 'Efectivo'">
                        <div class="grid gap-2">
                            <Label for="recibido">Recibido (opcional)</Label>
                            <Input
                                id="recibido"
                                v-model="recibido"
                                type="number"
                                min="0"
                                step="0.01"
                                inputmode="decimal"
                            />
                        </div>
                        <p
                            v-if="cambio !== null"
                            class="flex justify-between text-sm"
                            role="status"
                        >
                            <span class="text-muted-foreground">Cambio</span>
                            <span class="font-semibold">
                                {{ formatearMoneda(cambio) }}
                            </span>
                        </p>
                    </template>
                    <div v-else class="grid gap-2">
                        <Label for="referencia">
                            Referencia
                            {{
                                form.metodo_pago === 'Transferencia' ? '*' : ''
                            }}
                        </Label>
                        <Input
                            id="referencia"
                            v-model="form.referencia_transaccion"
                            maxlength="80"
                            :required="form.metodo_pago === 'Transferencia'"
                        />
                        <InputError :message="errores.referencia_transaccion" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="caja">Caja</Label>
                        <Input
                            id="caja"
                            v-model="form.caja"
                            required
                            maxlength="30"
                        />
                        <InputError :message="errores.caja" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="factura-tipo">Factura</Label>
                        <Select v-model="form.fiscal.tipo_identificacion">
                            <SelectTrigger
                                id="factura-tipo"
                                class="w-full"
                                data-test="factura-tipo"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="Automatica">
                                    Sin datos del comprador
                                </SelectItem>
                                <SelectItem
                                    v-if="admiteConsumidorFinal"
                                    value="ConsumidorFinal"
                                >
                                    Consumidor final
                                </SelectItem>
                                <SelectItem value="Cedula">Cédula</SelectItem>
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

                    <template v-if="conDatosDeFactura">
                        <div class="grid gap-2">
                            <Label for="factura-identificacion">Número *</Label>
                            <Input
                                id="factura-identificacion"
                                v-model="form.fiscal.identificacion"
                                required
                                maxlength="20"
                            />
                            <InputError
                                :message="errores['fiscal.identificacion']"
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label for="factura-razon">
                                Nombre o razón social *
                            </Label>
                            <Input
                                id="factura-razon"
                                v-model="form.fiscal.razon_social"
                                required
                                maxlength="300"
                            />
                            <InputError
                                :message="errores['fiscal.razon_social']"
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label for="factura-direccion">Dirección</Label>
                            <Input
                                id="factura-direccion"
                                v-model="form.fiscal.direccion"
                                maxlength="300"
                            />
                        </div>
                    </template>

                    <div class="grid gap-2">
                        <Label for="correo-comprador">
                            Correo del comprador (opcional)
                        </Label>
                        <Input
                            id="correo-comprador"
                            v-model="form.contacto.correo"
                            type="email"
                            maxlength="150"
                        />
                        <InputError :message="errores['contacto.correo']" />
                    </div>

                    <Button
                        type="submit"
                        class="w-full"
                        :disabled="form.processing || eleccionIncompleta"
                        data-test="registrar-venta"
                    >
                        Cobrar y emitir
                    </Button>
                </CardContent>
            </Card>
        </form>
    </div>
</template>
