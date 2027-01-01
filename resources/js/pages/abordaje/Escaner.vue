<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Camera,
    CameraOff,
    CheckCircle2,
    CloudOff,
    Download,
    RefreshCw,
    ScanLine,
    Trash2,
    Volume2,
    VolumeX,
    Wifi,
    XCircle,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, useTemplateRef } from 'vue';
import {
    escaner,
    padron as rutaPadron,
    sincronizar as rutaSincronizar,
} from '@/actions/App/Http/Controllers/AbordajeController';
import { store as rutaValidar } from '@/actions/App/Http/Controllers/ValidacionAbordajeController';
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
import { Label } from '@/components/ui/label';
import { useAlertas } from '@/composables/useAlertas';
import { useCamaraQr } from '@/composables/useCamaraQr';
import {
    borrarTodo,
    conservarPadrones,
    encolar,
    guardarPadron,
    leerAbordados,
    leerCola,
    leerPadron,
    marcarEnUso,
    quitarDeLaCola,
    recordarAbordado,
} from '@/lib/abordaje/almacen';
import { identificador, pedir, SinConexion } from '@/lib/abordaje/red';
import type {
    LecturaPendiente,
    Padron,
    PadronFirmado,
    Resultado,
    Sincronizacion,
} from '@/lib/abordaje/tipos';
import { abrirPadron, validarSinConexion } from '@/lib/abordaje/validacion';

type Salida = {
    id_viaje: number;
    fecha_hora_salida: string;
    ruta: string;
    estado_viaje: string;
    estaciones: string[];
};

type RespuestaDeValidacion = {
    veredicto: Resultado['veredicto'];
    observacion: string | null;
    boleto: {
        codigo_boleto: string;
        pasajero: { nombre: string; apellido: string };
        asiento: { numero: number; vagon: { numero: number } } | null;
    };
};

type Conflicto = Sincronizacion & { pasajero: string };

const props = defineProps<{ viajes: Salida[] }>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Escáner de andén', href: escaner() }] },
});

const CADA_CUANTO_SE_COMPRUEBA_LA_RED_MS = 10_000;
const CADA_CUANTO_SE_REFRESCA_EL_PADRON_MS = 60_000;

const idViaje = ref<number | null>(null);
const estacion = ref('');
const enLinea = ref(navigator.onLine);
const padron = ref<Padron | null>(null);
const avisoPadron = ref<string | null>(null);
const avisoSesion = ref<string | null>(null);
const cola = ref<LecturaPendiente[]>([]);
const conflictos = ref<Conflicto[]>([]);
const resultado = ref<Resultado | null>(null);
const duracion = ref<number | null>(null);
const codigoManual = ref('');
const ocupado = ref(false);
const sincronizando = ref(false);
const listoSinConexion = ref(false);
// crypto.subtle y la cámara solo existen en HTTPS o en localhost.
const seguro = window.isSecureContext;

const video = useTemplateRef<HTMLVideoElement>('video');
const { silenciado, preparar, avisar } = useAlertas();
const camara = useCamaraQr(video, (texto) => void procesar(texto));

const salida = computed(() =>
    props.viajes.find((viaje) => viaje.id_viaje === idViaje.value),
);

const dispositivo = (() => {
    const guardado = localStorage.getItem('ft-dispositivo') ?? identificador();
    localStorage.setItem('ft-dispositivo', guardado);

    return guardado;
})();

const estilos = {
    valido: {
        titulo: 'VÁLIDO',
        clase: 'bg-emerald-600 text-white',
        icono: CheckCircle2,
    },
    usado: {
        titulo: 'YA USADO',
        clase: 'bg-amber-400 text-black',
        icono: AlertTriangle,
    },
    invalido: {
        titulo: 'INVÁLIDO',
        clase: 'bg-red-600 text-white',
        icono: XCircle,
    },
} as const;

const claseCampo =
    'h-11 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50';

function hora(fecha: string): string {
    return new Intl.DateTimeFormat('es-EC', {
        timeStyle: 'short',
        timeZone: 'America/Guayaquil',
    }).format(new Date(fecha));
}

function sesionVencida(estado: number): boolean {
    if (![401, 403, 419].includes(estado)) {
        return false;
    }

    avisoSesion.value =
        'Tu sesión venció. Inicia sesión de nuevo para sincronizar; lo leído sigue guardado en este dispositivo.';

    return true;
}

async function descargarPadron(): Promise<void> {
    const viaje = idViaje.value;

    if (!viaje || !enLinea.value || !seguro) {
        return;
    }

    try {
        const { estado, cuerpo } = await pedir(
            rutaPadron.url(viaje),
            undefined,
            15_000,
        );

        if (estado !== 200) {
            if (!sesionVencida(estado)) {
                avisoPadron.value = 'No se pudo descargar el padrón.';
            }

            return;
        }

        const abierto = await abrirPadron(cuerpo as PadronFirmado);
        await guardarPadron(viaje, cuerpo as PadronFirmado);

        if (viaje === idViaje.value) {
            padron.value = abierto;
            avisoPadron.value = null;
        }
    } catch (error) {
        if (error instanceof SinConexion) {
            enLinea.value = false;

            return;
        }

        avisoPadron.value =
            error instanceof Error
                ? error.message
                : 'No se pudo guardar el padrón.';
    }
}

async function cargarPadronGuardado(): Promise<void> {
    padron.value = null;
    avisoPadron.value = null;

    if (!idViaje.value || !seguro) {
        return;
    }

    try {
        const guardado = await leerPadron(idViaje.value);
        padron.value = guardado ? await abrirPadron(guardado) : null;
    } catch {
        avisoPadron.value =
            'El padrón guardado no es válido: descárgalo de nuevo.';
    }
}

async function cambiarSalida(): Promise<void> {
    localStorage.setItem('ft-abordaje-viaje', String(idViaje.value));
    estacion.value = salida.value?.estaciones.includes(estacion.value)
        ? estacion.value
        : (salida.value?.estaciones[0] ?? '');
    resultado.value = null;
    await cargarPadronGuardado();
    await descargarPadron();
}

function recordarEstacion(): void {
    localStorage.setItem('ft-abordaje-estacion', estacion.value);
}

async function validarSinRed(
    lectura: string,
    datos: { id_local: string; momento: string },
): Promise<Resultado> {
    if (!padron.value) {
        return {
            veredicto: 'invalido',
            mensaje:
                'Sin conexión y sin padrón descargado: no se puede comprobar.',
            pasajero: null,
            asiento: null,
            codigo: null,
            sinConexion: true,
        };
    }

    const decision = await validarSinConexion(
        lectura,
        padron.value,
        await leerAbordados(),
    );

    if (decision.veredicto === 'valido' && decision.codigo) {
        await encolar({
            ...datos,
            lectura,
            estacion: estacion.value,
            id_viaje: padron.value.viaje.id_viaje,
            codigo: decision.codigo,
            pasajero: decision.pasajero ?? '',
        });
        await recordarAbordado(decision.codigo);
        cola.value = await leerCola();
    }

    return decision;
}

async function validarEnLinea(
    lectura: string,
    datos: { id_local: string; momento: string },
): Promise<Resultado> {
    const { estado, cuerpo } = await pedir(rutaValidar.url(), {
        codigo_boleto: lectura,
        estacion: estacion.value,
        id_viaje: idViaje.value,
        id_local: datos.id_local,
        id_dispositivo: dispositivo,
    });

    if (estado === 201) {
        const { veredicto, observacion, boleto } =
            cuerpo as RespuestaDeValidacion;

        if (veredicto !== 'invalido' && seguro) {
            await recordarAbordado(boleto.codigo_boleto);
        }

        return {
            veredicto,
            mensaje:
                veredicto === 'valido'
                    ? 'Abordaje registrado.'
                    : (observacion ?? 'Rechazado.'),
            pasajero: `${boleto.pasajero.nombre} ${boleto.pasajero.apellido}`,
            asiento: boleto.asiento
                ? `Vagón ${boleto.asiento.vagon.numero}, asiento ${boleto.asiento.numero}`
                : null,
            codigo: boleto.codigo_boleto,
            sinConexion: false,
        };
    }

    if (estado === 422) {
        const errores = (cuerpo as { errors?: Record<string, string[]> })
            .errors;

        // Un código escrito a mano que no existe llega con el mensaje genérico
        // de validación: en el andén se dice claro.
        const delCodigo =
            errores?.codigo_boleto && !lectura.startsWith('FT1.')
                ? 'El código no corresponde a ningún boleto.'
                : errores?.codigo_boleto?.[0];

        return {
            veredicto: 'invalido',
            mensaje:
                delCodigo ??
                Object.values(errores ?? {})[0]?.[0] ??
                'No se pudo validar.',
            pasajero: null,
            asiento: null,
            codigo: null,
            sinConexion: false,
        };
    }

    // Sesión vencida, demasiadas peticiones o fallo del servidor: decide el padrón.
    sesionVencida(estado);

    return validarSinRed(lectura, datos);
}

async function procesar(texto: string): Promise<void> {
    const lectura = texto.trim();

    if (!lectura || ocupado.value || !idViaje.value || !estacion.value) {
        return;
    }

    ocupado.value = true;
    const inicio = performance.now();
    // El mismo identificador sirve si la respuesta se pierde y hay que sincronizarlo.
    const datos = {
        id_local: identificador(),
        momento: new Date().toISOString(),
    };

    try {
        let decision: Resultado;

        try {
            decision = enLinea.value
                ? await validarEnLinea(lectura, datos)
                : await validarSinRed(lectura, datos);
        } catch (error) {
            if (!(error instanceof SinConexion)) {
                throw error;
            }

            enLinea.value = false;
            decision = await validarSinRed(lectura, datos);
        }

        resultado.value = decision;
        duracion.value = Math.round(performance.now() - inicio);
        avisar(decision.veredicto);
        codigoManual.value = '';
    } finally {
        ocupado.value = false;
    }
}

function validarCodigoEscrito(): void {
    preparar();
    void procesar(codigoManual.value);
}

function encenderCamara(): void {
    preparar();
    void camara.encender();
}

async function sincronizar(): Promise<void> {
    if (sincronizando.value || !enLinea.value || cola.value.length === 0) {
        return;
    }

    sincronizando.value = true;

    try {
        while (cola.value.length > 0) {
            const lote = cola.value.slice(0, 200);
            const { estado, cuerpo } = await pedir(
                rutaSincronizar.url(),
                {
                    id_dispositivo: dispositivo,
                    abordajes: lote.map(
                        ({
                            id_local,
                            lectura,
                            estacion,
                            momento,
                            id_viaje,
                        }) => ({
                            id_local,
                            lectura,
                            estacion,
                            momento,
                            id_viaje,
                        }),
                    ),
                },
                30_000,
            );

            if (estado !== 200) {
                sesionVencida(estado);

                return;
            }

            avisoSesion.value = null;

            // Solo sale de la cola lo que el servidor confirmó.
            for (const respuesta of (cuerpo as { resultados: Sincronizacion[] })
                .resultados) {
                if (['duplicado', 'rechazado'].includes(respuesta.resultado)) {
                    const pendiente = lote.find(
                        (l) => l.id_local === respuesta.id_local,
                    );
                    conflictos.value.unshift({
                        ...respuesta,
                        pasajero: pendiente?.pasajero ?? '',
                    });
                }

                await quitarDeLaCola(respuesta.id_local);
            }

            cola.value = await leerCola();
        }

        await descargarPadron();
    } catch (error) {
        if (!(error instanceof SinConexion)) {
            throw error;
        }

        enLinea.value = false;
    } finally {
        sincronizando.value = false;
    }
}

async function comprobarRed(): Promise<void> {
    const antes = enLinea.value;

    try {
        enLinea.value =
            navigator.onLine &&
            (await pedir('/up', undefined, 3000)).estado === 200;
    } catch {
        enLinea.value = false;
    }

    if (enLinea.value && !antes) {
        await sincronizar();
        await descargarPadron();
    }
}

function perderRed(): void {
    enLinea.value = false;
}

async function borrarDatos(): Promise<void> {
    const aviso = cola.value.length
        ? `Hay ${cola.value.length} abordajes sin sincronizar que se perderán. ¿Borrar de todos modos?`
        : '¿Borrar el padrón y los datos guardados en este dispositivo?';

    if (!window.confirm(aviso)) {
        return;
    }

    await borrarTodo();
    padron.value = null;
    cola.value = [];
    conflictos.value = [];
}

/** Deja la página y sus archivos guardados para poder recargarla sin red. */
async function prepararSinConexion(): Promise<void> {
    if (!seguro || !('serviceWorker' in navigator)) {
        return;
    }

    navigator.serviceWorker.addEventListener('message', (evento) => {
        if (evento.data?.tipo === 'precargado') {
            listoSinConexion.value = evento.data.listo;
        }
    });
    await navigator.serviceWorker.register('/sw-abordaje.js', {
        scope: '/abordaje',
    });
    const registro = await navigator.serviceWorker.getRegistration('/abordaje');
    const trabajador =
        registro?.active ?? registro?.installing ?? registro?.waiting;
    const enviar = () =>
        trabajador?.postMessage({
            tipo: 'precargar',
            urls: performance
                .getEntriesByType('resource')
                .map((entrada) => entrada.name)
                .filter((nombre) =>
                    nombre.startsWith(`${location.origin}/build/`),
                ),
        });

    if (trabajador?.state === 'activated') {
        enviar();
    } else {
        trabajador?.addEventListener('statechange', () => {
            if (trabajador.state === 'activated') {
                enviar();
            }
        });
    }
}

let comprobacion: number | undefined;
let refresco: number | undefined;

onMounted(async () => {
    window.addEventListener('online', comprobarRed);
    window.addEventListener('offline', perderRed);
    comprobacion = window.setInterval(
        comprobarRed,
        CADA_CUANTO_SE_COMPRUEBA_LA_RED_MS,
    );
    refresco = window.setInterval(
        descargarPadron,
        CADA_CUANTO_SE_REFRESCA_EL_PADRON_MS,
    );

    if (seguro) {
        marcarEnUso();
        cola.value = await leerCola();
        await conservarPadrones(props.viajes.map((viaje) => viaje.id_viaje));
    }

    const recordado = Number(localStorage.getItem('ft-abordaje-viaje'));
    idViaje.value =
        props.viajes.find((viaje) => viaje.id_viaje === recordado)?.id_viaje ??
        props.viajes.find(
            (viaje) => new Date(viaje.fecha_hora_salida) > new Date(),
        )?.id_viaje ??
        props.viajes[0]?.id_viaje ??
        null;
    estacion.value = localStorage.getItem('ft-abordaje-estacion') ?? '';

    if (idViaje.value) {
        await cambiarSalida();
    }

    await comprobarRed();
    await sincronizar();
    await prepararSinConexion();
});

onBeforeUnmount(() => {
    window.removeEventListener('online', comprobarRed);
    window.removeEventListener('offline', perderRed);
    window.clearInterval(comprobacion);
    window.clearInterval(refresco);
});
</script>

<template>
    <div class="mx-auto flex w-full max-w-md flex-1 flex-col gap-4 p-4">
        <Head title="Escáner de andén" />

        <div class="flex items-start justify-between gap-3">
            <Heading
                title="Escáner de andén"
                description="Control de abordaje de las salidas de hoy."
            />
            <Badge
                variant="outline"
                class="shrink-0 gap-1.5 px-2.5 py-1"
                :class="
                    enLinea
                        ? 'border-emerald-300 text-emerald-700 dark:text-emerald-300'
                        : 'border-amber-400 bg-amber-100 text-amber-900 dark:bg-amber-500/20 dark:text-amber-200'
                "
                data-test="estado-red"
            >
                <component :is="enLinea ? Wifi : CloudOff" class="size-3.5" />
                {{ enLinea ? 'En línea' : 'Sin conexión' }}
            </Badge>
        </div>

        <p
            v-if="!seguro"
            role="alert"
            class="rounded-md border border-amber-400 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200"
        >
            Esta dirección no es segura (HTTPS): no funcionan la cámara ni la
            validación sin conexión.
        </p>
        <p
            v-if="avisoSesion"
            role="alert"
            class="rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-800 dark:bg-red-500/10 dark:text-red-200"
        >
            {{ avisoSesion }}
        </p>

        <p
            v-if="viajes.length === 0"
            class="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            No hay salidas programadas para hoy.
        </p>

        <template v-else>
            <!-- Con la cámara encendida manda el visor: la salida se resume en una línea. -->
            <Card v-show="!camara.encendida.value">
                <CardContent class="grid gap-3">
                    <div class="grid gap-1.5">
                        <Label for="salida">Salida</Label>
                        <select
                            id="salida"
                            v-model="idViaje"
                            :class="claseCampo"
                            @change="cambiarSalida"
                        >
                            <option
                                v-for="viaje in viajes"
                                :key="viaje.id_viaje"
                                :value="viaje.id_viaje"
                            >
                                {{ hora(viaje.fecha_hora_salida) }} ·
                                {{ viaje.ruta }}
                                {{
                                    viaje.estado_viaje === 'Programado'
                                        ? ''
                                        : `(${viaje.estado_viaje})`
                                }}
                            </option>
                        </select>
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="estacion">Estación</Label>
                        <select
                            id="estacion"
                            v-model="estacion"
                            :class="claseCampo"
                            @change="recordarEstacion"
                        >
                            <option
                                v-for="nombre in salida?.estaciones ?? []"
                                :key="nombre"
                                :value="nombre"
                            >
                                {{ nombre }}
                            </option>
                        </select>
                    </div>
                    <div
                        class="flex items-center justify-between gap-3 text-xs text-muted-foreground"
                    >
                        <span data-test="estado-padron">
                            <template v-if="padron">
                                Padrón de {{ hora(padron.generado_en) }}:
                                {{ padron.boletos.length }}
                                {{
                                    padron.boletos.length === 1
                                        ? 'boleto'
                                        : 'boletos'
                                }}
                            </template>
                            <template v-else
                                >Sin padrón para validar sin conexión.</template
                            >
                            <template v-if="listoSinConexion">
                                · página guardada</template
                            >
                        </span>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="!enLinea || !seguro"
                            data-test="descargar-padron"
                            @click="descargarPadron"
                        >
                            <Download class="size-3.5" />
                            Actualizar
                        </Button>
                    </div>
                    <p
                        v-if="avisoPadron"
                        role="alert"
                        class="text-xs text-red-700 dark:text-red-300"
                    >
                        {{ avisoPadron }}
                    </p>
                </CardContent>
            </Card>

            <p
                v-if="camara.encendida.value && salida"
                class="text-center text-sm font-medium"
            >
                Salida de las {{ hora(salida.fecha_hora_salida) }} · en
                {{ estacion }}
            </p>

            <video
                ref="video"
                playsinline
                muted
                class="aspect-video w-full rounded-xl bg-black object-cover"
                :class="camara.encendida.value ? '' : 'hidden'"
            />

            <div aria-live="assertive" data-test="resultado">
                <div
                    v-if="resultado"
                    class="flex flex-col items-center gap-1 rounded-2xl px-4 py-6 text-center"
                    :class="estilos[resultado.veredicto].clase"
                >
                    <component
                        :is="estilos[resultado.veredicto].icono"
                        class="size-16"
                    />
                    <p class="text-4xl font-black tracking-wide">
                        {{ estilos[resultado.veredicto].titulo }}
                    </p>
                    <p v-if="resultado.pasajero" class="text-lg font-semibold">
                        {{ resultado.pasajero }}
                    </p>
                    <p v-if="resultado.asiento">{{ resultado.asiento }}</p>
                    <p class="text-sm">{{ resultado.mensaje }}</p>
                    <p class="text-xs opacity-80">
                        {{
                            resultado.sinConexion ? 'Sin conexión' : 'En línea'
                        }}
                        · {{ duracion }} ms
                    </p>
                </div>
                <div
                    v-else
                    class="flex flex-col items-center gap-2 rounded-2xl border border-dashed px-4 py-8 text-muted-foreground"
                >
                    <ScanLine class="size-10" />
                    <p class="text-sm">Listo para leer un boleto</p>
                </div>
            </div>

            <div class="space-y-2">
                <p
                    v-if="camara.error.value"
                    role="alert"
                    class="text-sm text-red-700 dark:text-red-300"
                >
                    {{ camara.error.value }}
                </p>
                <p
                    v-if="!camara.disponible"
                    class="text-sm text-muted-foreground"
                >
                    Este navegador no da acceso a la cámara; escribe o pega el
                    código.
                </p>
                <Button
                    v-else
                    type="button"
                    size="lg"
                    class="h-14 w-full text-base"
                    :variant="camara.encendida.value ? 'outline' : 'default'"
                    data-test="camara"
                    @click="
                        camara.encendida.value
                            ? camara.apagar()
                            : encenderCamara()
                    "
                >
                    <component
                        :is="camara.encendida.value ? CameraOff : Camera"
                        class="size-5"
                    />
                    {{
                        camara.encendida.value
                            ? 'Apagar cámara'
                            : 'Escanear con la cámara'
                    }}
                </Button>
            </div>

            <form class="flex gap-2" @submit.prevent="validarCodigoEscrito">
                <Label for="codigo" class="sr-only">Código del boleto</Label>
                <Input
                    id="codigo"
                    v-model="codigoManual"
                    class="h-12"
                    placeholder="Código del boleto o contenido del QR"
                    autocomplete="off"
                    autocapitalize="characters"
                    enterkeyhint="go"
                />
                <Button
                    type="submit"
                    class="h-12 px-5"
                    :disabled="ocupado || !codigoManual.trim()"
                >
                    Validar
                </Button>
            </form>
        </template>

        <Card v-if="cola.length || conflictos.length">
            <CardHeader>
                <CardTitle class="text-base">Cola de sincronización</CardTitle>
                <CardDescription data-test="pendientes">
                    {{ cola.length }}
                    {{
                        cola.length === 1
                            ? 'abordaje pendiente'
                            : 'abordajes pendientes'
                    }}
                </CardDescription>
            </CardHeader>
            <CardContent class="space-y-3">
                <ul v-if="cola.length" class="divide-y text-sm">
                    <li
                        v-for="lectura in cola"
                        :key="lectura.id_local"
                        class="flex justify-between gap-2 py-1.5"
                    >
                        <span>{{ lectura.pasajero }}</span>
                        <span class="text-muted-foreground">{{
                            hora(lectura.momento)
                        }}</span>
                    </li>
                </ul>
                <Button
                    v-if="cola.length"
                    type="button"
                    variant="outline"
                    class="w-full"
                    :disabled="!enLinea || sincronizando"
                    data-test="sincronizar"
                    @click="sincronizar"
                >
                    <RefreshCw
                        class="size-4"
                        :class="sincronizando ? 'animate-spin' : ''"
                    />
                    Sincronizar ahora
                </Button>
                <div
                    v-if="conflictos.length"
                    role="alert"
                    class="space-y-1"
                    data-test="conflictos"
                >
                    <p
                        class="text-sm font-medium text-red-700 dark:text-red-300"
                    >
                        Conflictos para revisar
                    </p>
                    <ul class="space-y-1 text-sm">
                        <li
                            v-for="conflicto in conflictos"
                            :key="conflicto.id_local"
                        >
                            {{ conflicto.pasajero || conflicto.codigo_boleto }}:
                            {{ conflicto.mensaje }}
                        </li>
                    </ul>
                </div>
            </CardContent>
        </Card>

        <div class="flex justify-between gap-2">
            <Button
                type="button"
                variant="ghost"
                size="sm"
                @click="silenciado = !silenciado"
            >
                <component
                    :is="silenciado ? VolumeX : Volume2"
                    class="size-4"
                />
                {{ silenciado ? 'Sonido apagado' : 'Sonido activo' }}
            </Button>
            <Button
                v-if="seguro"
                type="button"
                variant="ghost"
                size="sm"
                @click="borrarDatos"
            >
                <Trash2 class="size-4" />
                Borrar datos del dispositivo
            </Button>
        </div>
    </div>
</template>
