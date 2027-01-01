<script setup lang="ts">
import { Head, Link, setLayoutProps, useForm, usePoll } from '@inertiajs/vue3';
import { ArrowLeft, Search, TriangleAlert, WifiOff } from '@lucide/vue';
import { computed, ref, watchEffect } from 'vue';
import {
    show as mostrarIncidencia,
    store,
} from '@/actions/App/Http/Controllers/IncidenciaOperativaController';
import { index, show } from '@/actions/App/Http/Controllers/ViajeController';
import Heading from '@/components/Heading.vue';
import CamposContingencia from '@/components/incidencias/CamposContingencia.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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
import { manifiesto } from '@/routes/viajes';
import { clasesGravedad, etiquetaContingencia } from '@/lib/incidencias';
import type {
    BreadcrumbItem,
    GravedadIncidencia,
    Incidencia,
    PasajeroManifiesto,
    PermisosContingencia,
    TipoContingencia,
    ViajeManifiesto,
} from '@/types';

type Props = {
    viaje: ViajeManifiesto;
    vagones: number[];
    pasajeros: PasajeroManifiesto[];
    incidencias: Incidencia[];
    tipos: string[];
    gravedades: GravedadIncidencia[];
    permisos: PermisosContingencia & {
        reportar: boolean;
        verIncidencias: boolean;
    };
};

const props = defineProps<Props>();

watchEffect(() => {
    setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
        breadcrumbs: [
            { title: 'Viajes', href: index() },
            {
                title: `Viaje #${props.viaje.id_viaje}`,
                href: show(props.viaje.id_viaje),
            },
            { title: 'Manifiesto', href: manifiesto(props.viaje.id_viaje) },
        ],
    });
});

// El andén cambia mientras se mira: se vuelven a pedir solo los datos que se mueven.
usePoll(10000, { only: ['viaje', 'pasajeros', 'incidencias'] });

const filtroVagon = ref('TODOS');
const filtroEmbarque = ref<'TODOS' | 'ABORDADOS' | 'PENDIENTES'>('TODOS');
const filtroGravedad = ref<'TODAS' | GravedadIncidencia>('TODAS');
const busqueda = ref('');

const abordados = computed(
    () => props.pasajeros.filter((pasajero) => pasajero.abordado_en).length,
);
const ocupacion = computed(() =>
    props.viaje.capacidad_total > 0
        ? Math.round(
              (props.pasajeros.length / props.viaje.capacidad_total) * 100,
          )
        : 0,
);

const filtrados = computed(() => {
    const termino = busqueda.value.trim().toLowerCase();

    return props.pasajeros.filter(
        (pasajero) =>
            (filtroVagon.value === 'TODOS' ||
                String(pasajero.vagon) === filtroVagon.value) &&
            (filtroEmbarque.value === 'TODOS' ||
                (filtroEmbarque.value === 'ABORDADOS') ===
                    (pasajero.abordado_en !== null)) &&
            (!termino ||
                [
                    pasajero.nombre,
                    pasajero.codigo_boleto,
                    pasajero.codigo_reserva,
                ].some((campo) => campo.toLowerCase().includes(termino))),
    );
});

// Cada vagón con sus pasajeros filtrados y su avance de embarque completo.
const porVagon = computed(() =>
    [...new Set(filtrados.value.map((pasajero) => pasajero.vagon))].map(
        (vagon) => {
            const todos = props.pasajeros.filter((p) => p.vagon === vagon);

            return {
                vagon,
                pasajeros: filtrados.value.filter((p) => p.vagon === vagon),
                total: todos.length,
                abordados: todos.filter((p) => p.abordado_en).length,
            };
        },
    ),
);

const incidenciasFiltradas = computed(() =>
    props.incidencias.filter(
        (incidencia) =>
            filtroGravedad.value === 'TODAS' ||
            incidencia.nivel_gravedad === filtroGravedad.value,
    ),
);

const dialogoAbierto = ref(false);
const formulario = useForm({
    id_viaje: props.viaje.id_viaje,
    tipo_incidencia: '',
    descripcion: '',
    nivel_gravedad: 'Media' as GravedadIncidencia,
    tipo_contingencia: 'Novedad' as TipoContingencia,
    minutos_retraso: '' as string | number,
    acciones: '',
    notificar_pasajeros: false,
});

function abrirFormulario(): void {
    formulario.reset();
    formulario.clearErrors();
    dialogoAbierto.value = true;
}

function registrar(): void {
    formulario.submit(store(), {
        preserveScroll: true,
        onSuccess: () => {
            dialogoAbierto.value = false;
        },
    });
}

function fechaHora(fecha: string): string {
    return new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(fecha));
}

function hora(fecha: string): string {
    return new Intl.DateTimeFormat('es-EC', { timeStyle: 'short' }).format(
        new Date(fecha),
    );
}
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
        <Head :title="`Manifiesto del viaje #${viaje.id_viaje}`" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                :title="`${viaje.origen} → ${viaje.destino}`"
                :description="`${viaje.ruta} · salida ${fechaHora(viaje.fecha_hora_salida)}`"
            />
            <div class="flex flex-wrap items-center gap-2 md:shrink-0">
                <Badge
                    :variant="
                        viaje.estado_viaje === 'Cancelado' ||
                        viaje.estado_viaje === 'Suspendido'
                            ? 'destructive'
                            : 'secondary'
                    "
                    data-test="estado-viaje"
                >
                    {{ viaje.estado_viaje }}
                </Badge>
                <Button variant="outline" size="sm" as-child>
                    <Link :href="show(viaje.id_viaje)">
                        <ArrowLeft class="size-4" />
                        <span>Ver el viaje</span>
                    </Link>
                </Button>
                <Button
                    v-if="permisos.reportar"
                    size="sm"
                    data-test="registrar-novedad"
                    @click="abrirFormulario"
                >
                    <TriangleAlert class="size-4" />
                    <span>Registrar novedad</span>
                </Button>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <Card class="py-0">
                <CardContent class="p-4">
                    <p class="text-sm text-muted-foreground">Con boleto</p>
                    <p class="text-2xl font-semibold" data-test="total-boletos">
                        {{ pasajeros.length }}
                    </p>
                </CardContent>
            </Card>
            <Card class="py-0">
                <CardContent class="p-4">
                    <p class="text-sm text-muted-foreground">Abordados</p>
                    <p
                        class="text-2xl font-semibold"
                        data-test="total-abordados"
                    >
                        {{ abordados }}
                    </p>
                </CardContent>
            </Card>
            <Card class="py-0">
                <CardContent class="p-4">
                    <p class="text-sm text-muted-foreground">Por abordar</p>
                    <p class="text-2xl font-semibold">
                        {{ pasajeros.length - abordados }}
                    </p>
                </CardContent>
            </Card>
            <Card class="py-0">
                <CardContent class="p-4">
                    <p class="text-sm text-muted-foreground">Ocupación</p>
                    <p class="text-2xl font-semibold">{{ ocupacion }} %</p>
                </CardContent>
            </Card>
        </div>

        <Card>
            <CardHeader class="gap-3 border-b pb-4">
                <CardTitle class="text-base">Pasajeros por vagón</CardTitle>
                <div class="flex flex-col gap-3 sm:flex-row">
                    <Select v-model="filtroVagon">
                        <SelectTrigger
                            class="w-full sm:w-44"
                            aria-label="Filtrar por vagón"
                            data-test="filtro-vagon"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="TODOS"
                                >Todos los vagones</SelectItem
                            >
                            <SelectItem
                                v-for="numero in vagones"
                                :key="numero"
                                :value="String(numero)"
                            >
                                Vagón {{ numero }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <Select v-model="filtroEmbarque">
                        <SelectTrigger
                            class="w-full sm:w-44"
                            aria-label="Filtrar por embarque"
                            data-test="filtro-embarque"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="TODOS">Todos</SelectItem>
                            <SelectItem value="ABORDADOS">Abordados</SelectItem>
                            <SelectItem value="PENDIENTES"
                                >Por abordar</SelectItem
                            >
                        </SelectContent>
                    </Select>
                    <div class="relative w-full sm:w-72">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            v-model="busqueda"
                            type="search"
                            placeholder="Nombre, boleto u orden..."
                            class="pl-9"
                            data-test="buscar-pasajero"
                        />
                    </div>
                </div>
            </CardHeader>
            <CardContent class="space-y-6 p-4">
                <p
                    v-if="porVagon.length === 0"
                    class="py-8 text-center text-sm text-muted-foreground"
                >
                    {{
                        pasajeros.length === 0
                            ? 'Todavía no hay boletos emitidos para esta salida.'
                            : 'Ningún pasajero coincide con esos filtros.'
                    }}
                </p>

                <section
                    v-for="grupo in porVagon"
                    :key="grupo.vagon ?? 0"
                    :data-test="`vagon-${grupo.vagon}`"
                >
                    <h3 class="mb-2 text-sm font-semibold">
                        Vagón {{ grupo.vagon }}
                        <span class="font-normal text-muted-foreground">
                            · {{ grupo.abordados }} de {{ grupo.total }}
                            abordados
                        </span>
                    </h3>
                    <ul class="divide-y rounded-lg border">
                        <li
                            v-for="pasajero in grupo.pasajeros"
                            :key="pasajero.id_boleto"
                            class="flex flex-col gap-1 px-3 py-2 text-sm sm:flex-row sm:items-center sm:justify-between"
                            :data-test="`pasajero-${pasajero.id_boleto}`"
                        >
                            <div class="flex items-center gap-3">
                                <span
                                    class="w-8 shrink-0 text-center font-mono text-muted-foreground"
                                    :title="`Asiento ${pasajero.asiento}`"
                                >
                                    {{ pasajero.asiento }}
                                </span>
                                <div>
                                    <p class="font-medium">
                                        {{ pasajero.nombre }}
                                    </p>
                                    <p class="text-xs text-muted-foreground">
                                        {{ pasajero.documento }} ·
                                        {{ pasajero.categoria }} ·
                                        {{ pasajero.codigo_boleto }} · orden
                                        {{ pasajero.codigo_reserva }}
                                    </p>
                                </div>
                            </div>
                            <Badge
                                v-if="pasajero.abordado_en"
                                variant="outline"
                                class="w-fit border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300"
                            >
                                <WifiOff
                                    v-if="pasajero.sin_conexion"
                                    class="size-3"
                                    aria-label="Validado sin conexión"
                                />
                                Abordó {{ hora(pasajero.abordado_en) }} ·
                                {{ pasajero.estacion }}
                            </Badge>
                            <Badge v-else variant="outline" class="w-fit">
                                Por abordar
                            </Badge>
                        </li>
                    </ul>
                </section>
            </CardContent>
        </Card>

        <Card>
            <CardHeader
                class="flex flex-col gap-3 border-b pb-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <CardTitle class="text-base">Novedades del viaje</CardTitle>
                <Select v-model="filtroGravedad">
                    <SelectTrigger
                        class="w-full sm:w-48"
                        aria-label="Filtrar por gravedad"
                        data-test="filtro-gravedad"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="TODAS">Toda gravedad</SelectItem>
                        <SelectItem
                            v-for="gravedad in gravedades"
                            :key="gravedad"
                            :value="gravedad"
                        >
                            {{ gravedad }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </CardHeader>
            <CardContent class="space-y-3 p-4">
                <p
                    v-if="incidenciasFiltradas.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    {{
                        incidencias.length === 0
                            ? 'Sin novedades.'
                            : 'Ninguna con esa gravedad.'
                    }}
                </p>
                <article
                    v-for="incidencia in incidenciasFiltradas"
                    :key="incidencia.id_incidencia"
                    class="rounded-lg border p-3 text-sm"
                    :data-test="`novedad-${incidencia.id_incidencia}`"
                >
                    <div class="flex flex-wrap items-center gap-2">
                        <Badge
                            variant="outline"
                            :class="clasesGravedad(incidencia.nivel_gravedad)"
                        >
                            {{ incidencia.nivel_gravedad }}
                        </Badge>
                        <Badge
                            v-if="etiquetaContingencia(incidencia)"
                            variant="destructive"
                        >
                            {{ etiquetaContingencia(incidencia) }}
                        </Badge>
                        <span class="font-medium">{{
                            incidencia.tipo_incidencia
                        }}</span>
                        <span class="text-xs text-muted-foreground">
                            {{ fechaHora(incidencia.fecha_reporte) }} ·
                            {{ incidencia.estado_incidencia }}
                        </span>
                    </div>
                    <p class="mt-2 whitespace-pre-line">
                        {{ incidencia.descripcion }}
                    </p>
                    <p
                        v-if="incidencia.acciones"
                        class="mt-1 whitespace-pre-line text-muted-foreground"
                    >
                        Acciones: {{ incidencia.acciones }}
                    </p>
                    <p
                        v-if="
                            incidencia.boletos_afectados_count ||
                            permisos.verIncidencias
                        "
                        class="mt-2 text-xs text-muted-foreground"
                    >
                        <span v-if="incidencia.boletos_afectados_count">
                            {{ incidencia.boletos_afectados_count }} boleto(s)
                            afectados
                        </span>
                        <Link
                            v-if="permisos.verIncidencias"
                            :href="mostrarIncidencia(incidencia.id_incidencia)"
                            class="ml-2 underline underline-offset-4"
                        >
                            Ver detalle
                        </Link>
                    </p>
                </article>
            </CardContent>
        </Card>

        <Dialog v-model:open="dialogoAbierto">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <form class="space-y-6" @submit.prevent="registrar">
                    <DialogHeader class="space-y-2">
                        <DialogTitle>Registrar novedad del viaje</DialogTitle>
                        <DialogDescription>
                            {{ viaje.origen }} → {{ viaje.destino }} ·
                            {{ fechaHora(viaje.fecha_hora_salida) }}
                        </DialogDescription>
                    </DialogHeader>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <CamposContingencia
                            v-model:tipo="formulario.tipo_contingencia"
                            v-model:minutos="formulario.minutos_retraso"
                            v-model:notificar="formulario.notificar_pasajeros"
                            :permisos="permisos"
                            :errores="formulario.errors"
                        />

                        <div class="grid gap-2">
                            <Label>Causa *</Label>
                            <Select v-model="formulario.tipo_incidencia">
                                <SelectTrigger
                                    class="w-full"
                                    data-test="select-tipo"
                                >
                                    <SelectValue
                                        placeholder="Selecciona la causa"
                                    />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="tipo in tipos"
                                        :key="tipo"
                                        :value="tipo"
                                    >
                                        {{ tipo }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError
                                :message="formulario.errors.tipo_incidencia"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label>Gravedad</Label>
                            <Select v-model="formulario.nivel_gravedad">
                                <SelectTrigger class="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="gravedad in gravedades"
                                        :key="gravedad"
                                        :value="gravedad"
                                    >
                                        {{ gravedad }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div class="grid gap-2 sm:col-span-2">
                            <Label for="novedad-descripcion">Qué pasó *</Label>
                            <textarea
                                id="novedad-descripcion"
                                v-model="formulario.descripcion"
                                required
                                rows="3"
                                class="min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                data-test="novedad-descripcion"
                            />
                            <p class="text-xs text-muted-foreground">
                                Si se avisa a los pasajeros, este texto va en el
                                correo.
                            </p>
                            <InputError
                                :message="formulario.errors.descripcion"
                            />
                        </div>

                        <div class="grid gap-2 sm:col-span-2">
                            <Label for="novedad-acciones"
                                >Acciones de contingencia</Label
                            >
                            <textarea
                                id="novedad-acciones"
                                v-model="formulario.acciones"
                                rows="2"
                                class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            />
                            <InputError :message="formulario.errors.acciones" />
                        </div>

                        <InputError
                            class="sm:col-span-2"
                            :message="formulario.errors.id_viaje"
                        />
                    </div>

                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button type="button" variant="secondary"
                                >Cerrar</Button
                            >
                        </DialogClose>
                        <Button
                            type="submit"
                            :variant="
                                formulario.tipo_contingencia === 'Cancelacion'
                                    ? 'destructive'
                                    : 'default'
                            "
                            :disabled="
                                formulario.processing ||
                                !formulario.tipo_incidencia
                            "
                            data-test="guardar-novedad"
                        >
                            {{
                                formulario.processing
                                    ? 'Registrando...'
                                    : formulario.tipo_contingencia ===
                                        'Cancelacion'
                                      ? 'Cancelar el viaje y avisar'
                                      : 'Registrar'
                            }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
