<script setup lang="ts">
import { Head, router, useForm, useHttp, usePoll } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import {
    bloquear,
    cotizar,
    liberar,
    store,
} from '@/actions/App/Http/Controllers/CompraController';
import CasillaConsentimiento from '@/components/CasillaConsentimiento.vue';
import FormularioPasajeros from '@/components/compra/FormularioPasajeros.vue';
import MapaAsientos from '@/components/compra/MapaAsientos.vue';
import ResumenImportes from '@/components/compra/ResumenImportes.vue';
import TemporizadorBloqueo from '@/components/compra/TemporizadorBloqueo.vue';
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
    etiquetaCategoria,
    etiquetaDocumento,
    formatearFechaHora,
    nuevaClave,
    nuevoPasajero,
} from '@/lib/compra';
import { formatearMoneda } from '@/lib/vigencia';
import type {
    Bloqueo,
    Importes,
    PasajeroFormulario,
    TarifaCategoria,
    VagonMapa,
    ViajeEnVenta,
} from '@/types';

type Props = {
    viaje: ViajeEnVenta;
    vagones: VagonMapa[];
    bloqueo: Bloqueo | null;
    tarifas: TarifaCategoria[];
    porcentajeImpuesto: number;
    maxPasajeros: number;
    minutosBloqueo: number;
    categoriasConRespaldo: string[];
    pagoEnLinea: boolean;
    comprador: {
        nombre: string;
        correo: string;
        telefono: string | null;
        consentimientoPendiente: boolean;
    } | null;
};

const props = defineProps<Props>();

type Paso = 'asientos' | 'pasajeros' | 'resumen';

const PASOS: { clave: Paso; titulo: string }[] = [
    { clave: 'asientos', titulo: 'Asientos' },
    { clave: 'pasajeros', titulo: 'Pasajeros' },
    { clave: 'resumen', titulo: 'Resumen' },
];

const paso = ref<Paso>(props.bloqueo ? 'pasajeros' : 'asientos');
const seleccion = ref<number[]>(
    props.bloqueo?.asientos.map((asiento) => asiento.id_asiento) ?? [],
);
const aviso = ref('');
const titulo = ref<HTMLElement | null>(null);

// Al cambiar de paso, el foco va al título para que el lector de pantalla lo anuncie.
watch(paso, async () => {
    await nextTick();
    titulo.value?.focus();
});

const categoriaInicial = computed(
    () =>
        props.tarifas.find((tarifa) => tarifa.tipo_pasajero === 'Adulto')
            ?.tipo_pasajero ??
        props.tarifas[0]?.tipo_pasajero ??
        'Adulto',
);

const retencion = useForm({ asientos: [] as number[] });

const form = useForm<{
    pasajeros: PasajeroFormulario[];
    contacto: { nombre: string; correo: string; telefono: string };
    acepta_politica: boolean;
    clave_idempotencia: string;
}>({
    clave_idempotencia: nuevaClave(),
    pasajeros: [],
    contacto: {
        nombre: props.comprador?.nombre ?? '',
        correo: props.comprador?.correo ?? '',
        telefono: props.comprador?.telefono ?? '',
    },
    acepta_politica: false,
});

const errores = computed(() => form.errors as Record<string, string>);

// Hay un pasajero por cada asiento retenido; los datos ya escritos se conservan.
watch(
    () => props.bloqueo?.asientos.length ?? 0,
    (cantidad) => {
        if (cantidad === 0) {
            return;
        }

        const pasajeros = form.pasajeros.slice(0, cantidad);

        while (pasajeros.length < cantidad) {
            pasajeros.push(nuevoPasajero(categoriaInicial.value));
        }

        form.pasajeros = pasajeros;
    },
    { immediate: true },
);

const etiquetasAsientos = computed(
    () =>
        props.bloqueo?.asientos.map(
            (asiento) => `Vagón ${asiento.vagon}, asiento ${asiento.numero}`,
        ) ?? [],
);

// Si otro comprador toma un asiento que solo estaba marcado, se quita de la elección.
watch(
    () => props.vagones,
    (vagones) => {
        const disponibles = new Set(
            vagones.flatMap((vagon) =>
                vagon.asientos
                    .filter((asiento) =>
                        ['Libre', 'Seleccionado'].includes(asiento.estado),
                    )
                    .map((asiento) => asiento.id_asiento),
            ),
        );
        const vigentes = seleccion.value.filter((id) => disponibles.has(id));

        if (vigentes.length !== seleccion.value.length) {
            seleccion.value = vigentes;
            aviso.value =
                'Otro comprador tomó uno de los asientos que habías marcado.';
        }
    },
);

// La retención venció: se vuelve al mapa sin borrar lo que se escribió. Si el comprador
// soltó los asientos, la elección ya está vacía y no hay nada que avisar.
watch(
    () => props.bloqueo,
    (bloqueo, anterior) => {
        if (
            anterior &&
            !bloqueo &&
            !form.processing &&
            seleccion.value.length > 0
        ) {
            paso.value = 'asientos';
            seleccion.value = [];
            aviso.value =
                'El tiempo para completar la compra terminó y los asientos volvieron a la venta.';
        }
    },
);

// El mapa se actualiza solo con lo que compran o retienen los demás.
usePoll(10000, { only: ['vagones', 'bloqueo'] });

function actualizarMapa(): void {
    router.reload({ only: ['vagones', 'bloqueo'] });
}

function mismaEleccion(): boolean {
    const retenidos =
        props.bloqueo?.asientos.map((asiento) => asiento.id_asiento) ?? [];

    return (
        retenidos.length === seleccion.value.length &&
        retenidos.every((id) => seleccion.value.includes(id))
    );
}

function retener(): void {
    aviso.value = '';

    if (mismaEleccion()) {
        paso.value = 'pasajeros';

        return;
    }

    retencion.asientos = seleccion.value;
    retencion.post(bloquear.url(props.viaje.id_viaje), {
        only: ['vagones', 'bloqueo'],
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => (paso.value = 'pasajeros'),
        onError: actualizarMapa,
    });
}

function soltar(): void {
    router.delete(liberar.url(props.viaje.id_viaje), {
        only: ['vagones', 'bloqueo'],
        preserveScroll: true,
        preserveState: true,
        onBefore: () => {
            seleccion.value = [];
            paso.value = 'asientos';
        },
    });
}

const importes = ref<Importes | null>(null);
const cotizador = useHttp<
    { pasajeros: Omit<PasajeroFormulario, 'respaldo' | 'tiene_respaldo'>[] },
    Importes
>({ pasajeros: [] });

function revisar(): void {
    form.clearErrors();

    const faltantes = form.pasajeros
        .map((pasajero, indice) => ({ pasajero, indice }))
        .filter(
            ({ pasajero }) =>
                props.categoriasConRespaldo.includes(pasajero.tipo_pasajero) &&
                !pasajero.respaldo,
        );

    if (faltantes.length > 0) {
        faltantes.forEach(({ indice }) =>
            form.setError(
                `pasajeros.${indice}.respaldo` as 'pasajeros',
                'Adjunta el documento que respalda este descuento (JPG, PNG o PDF).',
            ),
        );

        return;
    }

    cotizador.pasajeros = form.pasajeros.map(
        ({ respaldo: _respaldo, tiene_respaldo: _tiene, ...datos }) => datos,
    );
    cotizador
        .post(cotizar.url(props.viaje.id_viaje), {
            onSuccess: (respuesta) => {
                importes.value = respuesta;
                paso.value = 'resumen';
            },
            onError: (nuevos) =>
                form.setError(nuevos as Record<'pasajeros', string>),
        })
        .catch(() =>
            toast.error(
                'No se pudo calcular el total. Inténtalo de nuevo en unos segundos.',
            ),
        );
}

function confirmar(): void {
    form.post(store.url(props.viaje.id_viaje), {
        preserveScroll: true,
        onError: (nuevos) => {
            const claves = Object.keys(nuevos);

            if (claves.includes('asientos')) {
                actualizarMapa();
                paso.value = 'asientos';
            } else if (claves.some((clave) => clave.startsWith('pasajeros.'))) {
                paso.value = 'pasajeros';
            }
        },
    });
}

const erroresGenerales = computed(() =>
    [
        retencion.errors.asientos,
        errores.value.asientos,
        errores.value.pasajeros,
        errores.value.id_viaje,
    ].filter(Boolean),
);
</script>

<template>
    <div class="mx-auto flex max-w-4xl flex-col gap-6 px-4 py-8">
        <Head title="Comprar boletos" />

        <div class="space-y-1">
            <h1 class="text-2xl font-bold md:text-3xl">
                {{ viaje.ruta.estacion_origen }} →
                {{ viaje.ruta.estacion_destino }}
            </h1>
            <p class="text-muted-foreground">
                {{ viaje.ruta.nombre }} ·
                {{ formatearFechaHora(viaje.fecha_hora_salida) }}
            </p>
        </div>

        <ol
            class="flex flex-wrap gap-2 text-sm"
            aria-label="Pasos de la compra"
        >
            <li
                v-for="(item, indice) in PASOS"
                :key="item.clave"
                class="rounded-full border px-3 py-1"
                :class="
                    item.clave === paso
                        ? 'border-primary bg-primary text-primary-foreground'
                        : 'text-muted-foreground'
                "
                :aria-current="item.clave === paso ? 'step' : undefined"
            >
                {{ indice + 1 }}. {{ item.titulo }}
            </li>
        </ol>

        <p
            v-if="tarifas.length === 0"
            class="rounded-md border p-4 text-muted-foreground"
        >
            Las tarifas de este viaje aún no se publican, así que todavía no se
            puede comprar.
        </p>

        <template v-else>
            <TemporizadorBloqueo
                v-if="bloqueo"
                :segundos="bloqueo.segundos"
                @vencido="actualizarMapa"
            />

            <div role="alert" class="space-y-1">
                <p
                    v-if="aviso"
                    class="text-sm text-amber-700 dark:text-amber-300"
                >
                    {{ aviso }}
                </p>
                <InputError
                    v-for="error in erroresGenerales"
                    :key="error"
                    :message="error"
                />
            </div>

            <Card v-if="paso === 'asientos'">
                <CardHeader>
                    <CardTitle>
                        <h2 ref="titulo" tabindex="-1">Elige tus asientos</h2>
                    </CardTitle>
                    <CardDescription>
                        Puedes elegir hasta {{ maxPasajeros }}. Al continuar
                        quedan reservados {{ minutosBloqueo }} minutos para ti.
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-4">
                    <MapaAsientos
                        v-model="seleccion"
                        :vagones="vagones"
                        :maximo="maxPasajeros"
                    />

                    <div
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
                        <p class="text-sm" role="status">
                            {{
                                seleccion.length === 1
                                    ? '1 asiento elegido'
                                    : `${seleccion.length} asientos elegidos`
                            }}
                        </p>
                        <Button
                            type="button"
                            :disabled="
                                seleccion.length === 0 || retencion.processing
                            "
                            data-test="retener-asientos"
                            @click="retener"
                        >
                            Continuar
                        </Button>
                    </div>
                </CardContent>
            </Card>

            <form
                v-else-if="paso === 'pasajeros'"
                class="space-y-6"
                @submit.prevent="revisar"
            >
                <Card>
                    <CardHeader>
                        <CardTitle>
                            <h2 ref="titulo" tabindex="-1">
                                Datos de los pasajeros
                            </h2>
                        </CardTitle>
                        <CardDescription>
                            El boleto es personal: escribe los datos como
                            figuran en el documento.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <FormularioPasajeros
                            v-model="form.pasajeros"
                            :tarifas="tarifas"
                            :errores="errores"
                            :categorias-con-respaldo="categoriasConRespaldo"
                            :etiquetas="etiquetasAsientos"
                        />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>
                            <h2>Contacto de la orden</h2>
                        </CardTitle>
                        <CardDescription>
                            Ahí enviaremos la confirmación de la compra.
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="grid gap-4 sm:grid-cols-3">
                        <div class="grid gap-2">
                            <Label for="contacto-nombre">Nombre *</Label>
                            <Input
                                id="contacto-nombre"
                                v-model="form.contacto.nombre"
                                required
                                maxlength="120"
                                autocomplete="name"
                            />
                            <InputError :message="errores['contacto.nombre']" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="contacto-correo">Correo *</Label>
                            <Input
                                id="contacto-correo"
                                v-model="form.contacto.correo"
                                type="email"
                                required
                                maxlength="150"
                                autocomplete="email"
                            />
                            <InputError :message="errores['contacto.correo']" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="contacto-telefono">Teléfono</Label>
                            <Input
                                id="contacto-telefono"
                                v-model="form.contacto.telefono"
                                type="tel"
                                maxlength="20"
                                autocomplete="tel"
                            />
                            <InputError
                                :message="errores['contacto.telefono']"
                            />
                        </div>
                    </CardContent>
                </Card>

                <div class="flex flex-wrap justify-between gap-3">
                    <div class="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="paso = 'asientos'"
                        >
                            Cambiar asientos
                        </Button>
                        <Button type="button" variant="ghost" @click="soltar">
                            Soltar asientos
                        </Button>
                    </div>
                    <Button
                        type="submit"
                        :disabled="!bloqueo || cotizador.processing"
                        data-test="revisar-orden"
                    >
                        Revisar resumen
                    </Button>
                </div>
            </form>

            <form
                v-else-if="importes"
                class="space-y-6"
                @submit.prevent="confirmar"
            >
                <Card>
                    <CardHeader>
                        <CardTitle>
                            <h2 ref="titulo" tabindex="-1">
                                Resumen de la orden
                            </h2>
                        </CardTitle>
                        <CardDescription>
                            {{ viaje.ruta.estacion_origen }} →
                            {{ viaje.ruta.estacion_destino }} ·
                            {{ formatearFechaHora(viaje.fecha_hora_salida) }}
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <ul class="divide-y">
                            <li
                                v-for="(pasajero, indice) in form.pasajeros"
                                :key="indice"
                                class="flex flex-wrap justify-between gap-2 py-3 text-sm"
                            >
                                <div>
                                    <p class="font-medium">
                                        {{ pasajero.nombre }}
                                        {{ pasajero.apellido }}
                                    </p>
                                    <p class="text-muted-foreground">
                                        {{
                                            etiquetaDocumento(
                                                pasajero.tipo_documento,
                                            )
                                        }}
                                        {{ pasajero.identificacion }} ·
                                        {{
                                            etiquetaCategoria(
                                                pasajero.tipo_pasajero,
                                            )
                                        }}
                                        · {{ etiquetasAsientos[indice] }}
                                    </p>
                                </div>
                                <div
                                    v-if="importes.lineas?.[indice]"
                                    class="text-right"
                                >
                                    <p class="font-medium">
                                        {{
                                            formatearMoneda(
                                                importes.lineas[indice].precio,
                                            )
                                        }}
                                    </p>
                                    <p
                                        v-if="
                                            Number(
                                                importes.lineas[indice]
                                                    .porcentaje,
                                            ) > 0
                                        "
                                        class="text-muted-foreground"
                                    >
                                        {{
                                            Number(
                                                importes.lineas[indice]
                                                    .porcentaje,
                                            )
                                        }}
                                        % de descuento
                                    </p>
                                </div>
                            </li>
                        </ul>

                        <ResumenImportes :importes="importes" />

                        <CasillaConsentimiento
                            v-if="
                                !comprador || comprador.consentimientoPendiente
                            "
                            v-model="form.acepta_politica"
                            :error="errores.acepta_politica"
                        />
                        <p class="text-sm text-muted-foreground">
                            {{
                                pagoEnLinea
                                    ? 'Al confirmar podrás pagar en línea o en la taquilla.'
                                    : 'El pago se hace en la taquilla.'
                            }}
                            La orden se anula sola si no se paga a tiempo.
                        </p>
                    </CardContent>
                </Card>

                <div class="flex flex-wrap justify-between gap-3">
                    <Button
                        type="button"
                        variant="outline"
                        @click="paso = 'pasajeros'"
                    >
                        Corregir datos
                    </Button>
                    <Button
                        type="submit"
                        :disabled="!bloqueo || form.processing"
                        data-test="confirmar-orden"
                    >
                        Confirmar orden
                    </Button>
                </div>
            </form>
        </template>
    </div>
</template>
