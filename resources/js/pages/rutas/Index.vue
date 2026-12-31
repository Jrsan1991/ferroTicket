<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Eye, MapPin, Pencil, Plus, Route, Search, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import { index as estacionesIndex } from '@/actions/App/Http/Controllers/EstacionController';
import {
    destroy,
    index,
    show,
    store,
    update,
} from '@/actions/App/Http/Controllers/RutaFerroviariaController';
import EditorParadas from '@/components/EditorParadas.vue';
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
import type { ParadaResumen, PermisosRutas, RutaDetalle } from '@/types';

type Props = {
    rutas: RutaDetalle[];
    estaciones: Pick<ParadaResumen, 'id_estacion' | 'nombre'>[];
    permisos: PermisosRutas;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Rutas', href: index() }],
    },
});

const busqueda = ref('');
const rutaEnEdicion = ref<RutaDetalle | null>(null);
const rutaParaEliminar = ref<RutaDetalle | null>(null);
const dialogoFormularioAbierto = ref(false);
const dialogoEliminarAbierto = ref(false);
const eliminando = ref(false);

const formulario = useForm({
    codigo_ruta: '',
    nombre: '',
    paradas: [] as number[],
    distancia_km: '',
    estado_ruta: 'Activa',
});

// Las estaciones activas más las que ya usa la ruta en edición.
const estacionesDelFormulario = computed(() => {
    const extra = (rutaEnEdicion.value?.paradas ?? []).filter(
        (parada) =>
            !props.estaciones.some(
                (estacion) => estacion.id_estacion === parada.id_estacion,
            ),
    );

    return [...props.estaciones, ...extra];
});

// Primer error de cualquier posición de la lista de paradas.
const errorDeParadas = computed(
    () =>
        Object.entries(formulario.errors).find(([campo]) =>
            campo.startsWith('paradas'),
        )?.[1],
);

// Filtra las rutas por código, nombre y estaciones.
const rutasFiltradas = computed(() => {
    const termino = busqueda.value.trim().toLowerCase();

    if (!termino) {
        return props.rutas;
    }

    return props.rutas.filter((ruta) =>
        [
            ruta.codigo_ruta,
            ruta.nombre,
            ruta.estacion_origen,
            ruta.estacion_destino,
            ...(ruta.paradas ?? []).map((parada) => parada.nombre),
        ].some((campo) => campo.toLowerCase().includes(termino)),
    );
});

// Devuelve las clases visuales según el estado de la ruta.
function clasesEstado(estado: string): string {
    return estado === 'Activa'
        ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300'
        : 'border-zinc-200 bg-zinc-50 text-zinc-600 dark:border-zinc-500/30 dark:bg-zinc-500/10 dark:text-zinc-300';
}

// Abre el formulario vacío para registrar una nueva ruta.
function abrirCreacion(): void {
    rutaEnEdicion.value = null;
    formulario.reset();
    formulario.clearErrors();
    dialogoFormularioAbierto.value = true;
}

// Abre el formulario precargado con los datos de la ruta seleccionada.
function abrirEdicion(ruta: RutaDetalle): void {
    rutaEnEdicion.value = ruta;
    formulario.clearErrors();
    formulario.codigo_ruta = ruta.codigo_ruta;
    formulario.nombre = ruta.nombre;
    formulario.paradas = (ruta.paradas ?? []).map(
        (parada) => parada.id_estacion,
    );
    formulario.distancia_km = String(ruta.distancia_km);
    formulario.estado_ruta = ruta.estado_ruta;
    dialogoFormularioAbierto.value = true;
}

// Envía el formulario para crear o actualizar la ruta según corresponda.
function guardar(): void {
    const destino = rutaEnEdicion.value
        ? update(rutaEnEdicion.value.id_ruta)
        : store();

    formulario.submit(destino, {
        preserveScroll: true,
        onSuccess: () => {
            dialogoFormularioAbierto.value = false;
        },
    });
}

// Abre el diálogo de confirmación para eliminar la ruta.
function solicitarEliminacion(ruta: RutaDetalle): void {
    rutaParaEliminar.value = ruta;
    dialogoEliminarAbierto.value = true;
}

// Elimina la ruta seleccionada y cierra el diálogo al terminar.
function confirmarEliminacion(): void {
    if (!rutaParaEliminar.value) {
        return;
    }

    eliminando.value = true;

    useForm({}).submit(destroy(rutaParaEliminar.value.id_ruta), {
        preserveScroll: true,
        onFinish: () => {
            eliminando.value = false;
            dialogoEliminarAbierto.value = false;
            rutaParaEliminar.value = null;
        },
    });
}
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
        <Head title="Rutas" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                title="Rutas ferroviarias"
                description="Administra los trayectos, estaciones y distancias del servicio."
            />

            <div class="flex flex-wrap gap-2">
                <Button
                    v-if="permisos.gestionarEstaciones"
                    variant="outline"
                    as-child
                >
                    <Link :href="estacionesIndex()" data-test="ir-a-estaciones">
                        <MapPin class="size-4" />
                        <span>Estaciones</span>
                    </Link>
                </Button>
                <Button
                    v-if="permisos.crear"
                    data-test="nueva-ruta"
                    @click="abrirCreacion"
                >
                    <Plus class="size-4" />
                    <span>Nueva ruta</span>
                </Button>
            </div>
        </div>

        <Card>
            <CardHeader class="border-b pb-4">
                <div
                    class="flex flex-col justify-between gap-4 md:flex-row md:items-center"
                >
                    <div>
                        <CardTitle class="text-base"
                            >Listado de rutas</CardTitle
                        >
                        <CardDescription>
                            Mostrando {{ rutasFiltradas.length }} de
                            {{ rutas.length }} rutas
                        </CardDescription>
                    </div>

                    <div class="relative w-full md:w-72">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            v-model="busqueda"
                            type="search"
                            placeholder="Buscar código, nombre o estación..."
                            class="pl-9"
                            data-test="buscar-rutas-input"
                        />
                    </div>
                </div>
            </CardHeader>

            <CardContent class="p-0">
                <div
                    v-if="rutasFiltradas.length === 0"
                    class="flex flex-col items-center justify-center gap-3 px-6 py-14 text-center"
                >
                    <div
                        class="flex size-12 items-center justify-center rounded-full bg-muted"
                    >
                        <Route class="size-6 text-muted-foreground" />
                    </div>
                    <p class="font-medium text-foreground">
                        {{
                            rutas.length === 0
                                ? 'Aún no hay rutas registradas'
                                : 'No se encontraron rutas con ese término'
                        }}
                    </p>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-b bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="px-4 py-3">Código / Nombre</th>
                                <th class="px-4 py-3">Trayecto</th>
                                <th class="px-4 py-3">Distancia</th>
                                <th class="px-4 py-3">Viajes</th>
                                <th class="px-4 py-3">Estado</th>
                                <th class="px-4 py-3 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="ruta in rutasFiltradas"
                                :key="ruta.id_ruta"
                                class="transition-colors hover:bg-muted/30"
                                :data-test="`fila-ruta-${ruta.id_ruta}`"
                            >
                                <td class="px-4 py-3.5 align-middle">
                                    <div
                                        class="font-mono text-xs font-semibold"
                                    >
                                        {{ ruta.codigo_ruta }}
                                    </div>
                                    <div class="mt-0.5 text-foreground">
                                        {{ ruta.nombre }}
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 align-middle">
                                    {{ ruta.estacion_origen }} →
                                    {{ ruta.estacion_destino }}
                                    <div
                                        v-if="(ruta.paradas?.length ?? 0) > 2"
                                        class="mt-0.5 text-xs text-muted-foreground"
                                    >
                                        {{ (ruta.paradas?.length ?? 0) - 2 }}
                                        parada(s) intermedia(s)
                                    </div>
                                </td>
                                <td
                                    class="px-4 py-3.5 align-middle whitespace-nowrap"
                                >
                                    {{ ruta.distancia_km }} km
                                </td>
                                <td class="px-4 py-3.5 align-middle">
                                    {{ ruta.viajes_count ?? 0 }}
                                </td>
                                <td class="px-4 py-3.5 align-middle">
                                    <Badge
                                        variant="outline"
                                        :class="clasesEstado(ruta.estado_ruta)"
                                    >
                                        {{ ruta.estado_ruta }}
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
                                                :href="show(ruta.id_ruta)"
                                                prefetch
                                                :data-test="`ver-ruta-${ruta.id_ruta}`"
                                            >
                                                <Eye class="size-3.5" />
                                                <span>Ver</span>
                                            </Link>
                                        </Button>
                                        <Button
                                            v-if="permisos.editar"
                                            variant="outline"
                                            size="sm"
                                            :data-test="`editar-ruta-${ruta.id_ruta}`"
                                            @click="abrirEdicion(ruta)"
                                        >
                                            <Pencil class="size-3.5" />
                                            <span>Editar</span>
                                        </Button>
                                        <Button
                                            v-if="permisos.eliminar"
                                            variant="destructive"
                                            size="sm"
                                            :data-test="`eliminar-ruta-${ruta.id_ruta}`"
                                            @click="solicitarEliminacion(ruta)"
                                        >
                                            <Trash2 class="size-3.5" />
                                            <span>Eliminar</span>
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </CardContent>
        </Card>

        <!-- Diálogo para crear o editar una ruta -->
        <Dialog v-model:open="dialogoFormularioAbierto">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <form class="space-y-6" @submit.prevent="guardar">
                    <DialogHeader class="space-y-2">
                        <DialogTitle>
                            {{ rutaEnEdicion ? 'Editar ruta' : 'Nueva ruta' }}
                        </DialogTitle>
                        <DialogDescription>
                            Los cambios se publican al instante. Las rutas
                            inactivas no se muestran al público ni admiten
                            nuevos viajes.
                        </DialogDescription>
                    </DialogHeader>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="ruta-codigo">Código *</Label>
                            <Input
                                id="ruta-codigo"
                                v-model="formulario.codigo_ruta"
                                required
                                maxlength="20"
                            />
                            <InputError
                                :message="formulario.errors.codigo_ruta"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label for="ruta-nombre">Nombre *</Label>
                            <Input
                                id="ruta-nombre"
                                v-model="formulario.nombre"
                                required
                                maxlength="120"
                            />
                            <InputError :message="formulario.errors.nombre" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="ruta-distancia">Distancia (km) *</Label>
                            <Input
                                id="ruta-distancia"
                                v-model="formulario.distancia_km"
                                type="number"
                                step="0.01"
                                min="0.01"
                                required
                            />
                            <InputError
                                :message="formulario.errors.distancia_km"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label>Estado</Label>
                            <Select v-model="formulario.estado_ruta">
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="Activa"
                                        >Activa</SelectItem
                                    >
                                    <SelectItem value="Inactiva"
                                        >Inactiva</SelectItem
                                    >
                                </SelectContent>
                            </Select>
                            <InputError
                                :message="formulario.errors.estado_ruta"
                            />
                        </div>

                        <div class="grid gap-2 sm:col-span-2">
                            <Label
                                >Recorrido: origen, paradas y destino *</Label
                            >
                            <EditorParadas
                                v-model="formulario.paradas"
                                :estaciones="estacionesDelFormulario"
                            />
                            <InputError :message="errorDeParadas" />
                            <p
                                v-if="estaciones.length < 2"
                                class="text-xs text-muted-foreground"
                            >
                                Registra al menos dos estaciones activas en
                                <Link
                                    :href="estacionesIndex()"
                                    class="underline underline-offset-4"
                                    >Estaciones</Link
                                >.
                            </p>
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
                            :disabled="formulario.processing"
                            data-test="guardar-ruta"
                        >
                            {{
                                formulario.processing
                                    ? 'Guardando...'
                                    : 'Guardar'
                            }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Diálogo de confirmación para eliminar una ruta -->
        <Dialog v-model:open="dialogoEliminarAbierto">
            <DialogContent>
                <DialogHeader class="space-y-3">
                    <DialogTitle>¿Eliminar esta ruta?</DialogTitle>
                    <DialogDescription>
                        Se eliminará la ruta
                        <strong class="text-foreground">{{
                            rutaParaEliminar?.nombre
                        }}</strong
                        >. No es posible si tiene viajes, tarifas o atractivos
                        asociados.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary"
                            >Cancelar</Button
                        >
                    </DialogClose>
                    <Button
                        variant="destructive"
                        :disabled="eliminando"
                        data-test="confirmar-eliminar-ruta"
                        @click="confirmarEliminacion"
                    >
                        {{ eliminando ? 'Eliminando...' : 'Eliminar' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
