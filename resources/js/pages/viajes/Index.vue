<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Eye, Pencil, Plus, Search, Trash2, TrainFront } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    destroy,
    index,
    show,
    store,
    update,
} from '@/actions/App/Http/Controllers/ViajeController';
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
import type {
    EstadoViaje,
    PermisosGestion,
    RutaOpcion,
    ViajeDetalle,
} from '@/types';

type Props = {
    viajes: ViajeDetalle[];
    rutas: RutaOpcion[];
    estados: EstadoViaje[];
    permisos: PermisosGestion;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Viajes', href: index() }],
    },
});

const busqueda = ref('');
const filtroEstado = ref<'TODOS' | EstadoViaje>('TODOS');
const viajeEnEdicion = ref<ViajeDetalle | null>(null);
const viajeParaEliminar = ref<ViajeDetalle | null>(null);
const dialogoFormularioAbierto = ref(false);
const dialogoEliminarAbierto = ref(false);
const eliminando = ref(false);

const formulario = useForm({
    id_ruta: '',
    fecha_hora_salida: '',
    fecha_hora_llegada: '',
    capacidad_total: '',
    asientos_disponibles: '',
    precio_base: '',
    estado_viaje: 'Programado',
});

// Filtra los viajes por ruta y estado seleccionado.
const viajesFiltrados = computed(() => {
    const termino = busqueda.value.trim().toLowerCase();

    return props.viajes.filter((viaje) => {
        if (
            filtroEstado.value !== 'TODOS' &&
            viaje.estado_viaje !== filtroEstado.value
        ) {
            return false;
        }

        if (!termino) {
            return true;
        }

        const ruta = viaje.ruta;

        return [
            ruta?.nombre ?? '',
            ruta?.estacion_origen ?? '',
            ruta?.estacion_destino ?? '',
        ].some((campo) => campo.toLowerCase().includes(termino));
    });
});

// Devuelve las clases visuales según el estado del viaje.
function clasesEstado(estado: EstadoViaje): string {
    switch (estado) {
        case 'Programado':
            return 'border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-500/30 dark:bg-sky-500/10 dark:text-sky-300';
        case 'En curso':
            return 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300';
        case 'Finalizado':
            return 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300';
        case 'Cancelado':
            return 'border-red-200 bg-red-50 text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300';
    }
}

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
        return 'Sin definir';
    }

    return new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(fecha));
}

// Convierte una fecha ISO al valor local que espera un input datetime-local.
function aInputLocal(fecha: string | null): string {
    if (!fecha) {
        return '';
    }

    const date = new Date(fecha);
    const local = new Date(date.getTime() - date.getTimezoneOffset() * 60000);

    return local.toISOString().slice(0, 16);
}

// Convierte el valor de un input datetime-local a ISO UTC para el servidor.
function aIso(valor: string): string | null {
    return valor ? new Date(valor).toISOString() : null;
}

// Abre el formulario vacío para programar un nuevo viaje.
function abrirCreacion(): void {
    viajeEnEdicion.value = null;
    formulario.reset();
    formulario.clearErrors();
    dialogoFormularioAbierto.value = true;
}

// Abre el formulario precargado con los datos del viaje seleccionado.
function abrirEdicion(viaje: ViajeDetalle): void {
    viajeEnEdicion.value = viaje;
    formulario.clearErrors();
    formulario.id_ruta = String(viaje.id_ruta);
    formulario.fecha_hora_salida = aInputLocal(viaje.fecha_hora_salida);
    formulario.fecha_hora_llegada = aInputLocal(viaje.fecha_hora_llegada);
    formulario.capacidad_total = String(viaje.capacidad_total);
    formulario.asientos_disponibles = String(viaje.asientos_disponibles);
    formulario.precio_base = viaje.precio_base;
    formulario.estado_viaje = viaje.estado_viaje;
    dialogoFormularioAbierto.value = true;
}

// Envía el formulario para crear o actualizar el viaje según corresponda.
function guardar(): void {
    const edicion = viajeEnEdicion.value;
    const destino = edicion ? update(edicion.id_viaje) : store();

    formulario
        .transform((datos) => ({
            id_ruta: datos.id_ruta,
            fecha_hora_salida: aIso(datos.fecha_hora_salida),
            fecha_hora_llegada: aIso(datos.fecha_hora_llegada),
            capacidad_total: datos.capacidad_total,
            precio_base: datos.precio_base,
            ...(edicion
                ? {
                      asientos_disponibles: datos.asientos_disponibles,
                      estado_viaje: datos.estado_viaje,
                  }
                : {}),
        }))
        .submit(destino, {
            preserveScroll: true,
            onSuccess: () => {
                dialogoFormularioAbierto.value = false;
            },
        });
}

// Abre el diálogo de confirmación para eliminar el viaje.
function solicitarEliminacion(viaje: ViajeDetalle): void {
    viajeParaEliminar.value = viaje;
    dialogoEliminarAbierto.value = true;
}

// Elimina el viaje seleccionado y cierra el diálogo al terminar.
function confirmarEliminacion(): void {
    if (!viajeParaEliminar.value) {
        return;
    }

    eliminando.value = true;

    useForm({}).submit(destroy(viajeParaEliminar.value.id_viaje), {
        preserveScroll: true,
        onFinish: () => {
            eliminando.value = false;
            dialogoEliminarAbierto.value = false;
            viajeParaEliminar.value = null;
        },
    });
}
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
        <Head title="Viajes" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                title="Viajes"
                description="Programación de salidas, capacidad y disponibilidad de asientos."
            />

            <Button
                v-if="permisos.crear"
                data-test="nuevo-viaje"
                @click="abrirCreacion"
            >
                <Plus class="size-4" />
                <span>Nuevo viaje</span>
            </Button>
        </div>

        <Card>
            <CardHeader class="border-b pb-4">
                <div
                    class="flex flex-col justify-between gap-4 md:flex-row md:items-center"
                >
                    <div>
                        <CardTitle class="text-base"
                            >Listado de viajes</CardTitle
                        >
                        <CardDescription>
                            Mostrando {{ viajesFiltrados.length }} de
                            {{ viajes.length }} viajes
                        </CardDescription>
                    </div>

                    <div
                        class="flex flex-col gap-3 sm:flex-row sm:items-center"
                    >
                        <div class="relative w-full sm:w-72">
                            <Search
                                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <Input
                                v-model="busqueda"
                                type="search"
                                placeholder="Buscar ruta o estación..."
                                class="pl-9"
                                data-test="buscar-viajes-input"
                            />
                        </div>

                        <Select v-model="filtroEstado">
                            <SelectTrigger
                                class="w-full sm:w-44"
                                aria-label="Filtrar por estado"
                            >
                                <SelectValue placeholder="Estado" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="TODOS"
                                    >Todos los estados</SelectItem
                                >
                                <SelectItem
                                    v-for="estado in estados"
                                    :key="estado"
                                    :value="estado"
                                >
                                    {{ estado }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>
            </CardHeader>

            <CardContent class="p-0">
                <div
                    v-if="viajesFiltrados.length === 0"
                    class="flex flex-col items-center justify-center gap-3 px-6 py-14 text-center"
                >
                    <div
                        class="flex size-12 items-center justify-center rounded-full bg-muted"
                    >
                        <TrainFront class="size-6 text-muted-foreground" />
                    </div>
                    <p class="font-medium text-foreground">
                        {{
                            viajes.length === 0
                                ? 'Aún no hay viajes programados'
                                : 'No se encontraron viajes con esos filtros'
                        }}
                    </p>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-b bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="px-4 py-3">Ruta</th>
                                <th class="px-4 py-3">Salida</th>
                                <th class="px-4 py-3">Asientos</th>
                                <th class="px-4 py-3">Precio base</th>
                                <th class="px-4 py-3">Estado</th>
                                <th class="px-4 py-3 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="viaje in viajesFiltrados"
                                :key="viaje.id_viaje"
                                class="transition-colors hover:bg-muted/30"
                                :data-test="`fila-viaje-${viaje.id_viaje}`"
                            >
                                <td class="px-4 py-3.5 align-middle">
                                    <div class="font-medium text-foreground">
                                        {{ viaje.ruta?.estacion_origen }} →
                                        {{ viaje.ruta?.estacion_destino }}
                                    </div>
                                    <div
                                        class="mt-0.5 text-xs text-muted-foreground"
                                    >
                                        {{ viaje.ruta?.nombre }}
                                    </div>
                                </td>
                                <td
                                    class="px-4 py-3.5 align-middle whitespace-nowrap"
                                >
                                    {{
                                        formatearFechaHora(
                                            viaje.fecha_hora_salida,
                                        )
                                    }}
                                </td>
                                <td class="px-4 py-3.5 align-middle">
                                    {{ viaje.asientos_disponibles }} /
                                    {{ viaje.capacidad_total }}
                                </td>
                                <td class="px-4 py-3.5 align-middle">
                                    {{ formatearMoneda(viaje.precio_base) }}
                                </td>
                                <td class="px-4 py-3.5 align-middle">
                                    <Badge
                                        variant="outline"
                                        :class="
                                            clasesEstado(viaje.estado_viaje)
                                        "
                                    >
                                        {{ viaje.estado_viaje }}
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
                                                :href="show(viaje.id_viaje)"
                                                prefetch
                                                :data-test="`ver-viaje-${viaje.id_viaje}`"
                                            >
                                                <Eye class="size-3.5" />
                                                <span>Ver</span>
                                            </Link>
                                        </Button>
                                        <Button
                                            v-if="permisos.editar"
                                            variant="outline"
                                            size="sm"
                                            :data-test="`editar-viaje-${viaje.id_viaje}`"
                                            @click="abrirEdicion(viaje)"
                                        >
                                            <Pencil class="size-3.5" />
                                            <span>Editar</span>
                                        </Button>
                                        <Button
                                            v-if="permisos.eliminar"
                                            variant="destructive"
                                            size="sm"
                                            :data-test="`eliminar-viaje-${viaje.id_viaje}`"
                                            @click="solicitarEliminacion(viaje)"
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

        <!-- Diálogo para crear o editar un viaje -->
        <Dialog v-model:open="dialogoFormularioAbierto">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <form class="space-y-6" @submit.prevent="guardar">
                    <DialogHeader class="space-y-2">
                        <DialogTitle>
                            {{
                                viajeEnEdicion ? 'Editar viaje' : 'Nuevo viaje'
                            }}
                        </DialogTitle>
                        <DialogDescription>
                            Solo se pueden programar viajes en rutas activas.
                        </DialogDescription>
                    </DialogHeader>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2 sm:col-span-2">
                            <Label>Ruta *</Label>
                            <Select v-model="formulario.id_ruta">
                                <SelectTrigger data-test="select-ruta">
                                    <SelectValue
                                        placeholder="Selecciona una ruta"
                                    />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="ruta in rutas"
                                        :key="ruta.id_ruta"
                                        :value="String(ruta.id_ruta)"
                                    >
                                        {{ ruta.codigo_ruta }} ·
                                        {{ ruta.estacion_origen }} →
                                        {{ ruta.estacion_destino }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="formulario.errors.id_ruta" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="viaje-salida">Salida *</Label>
                            <Input
                                id="viaje-salida"
                                v-model="formulario.fecha_hora_salida"
                                type="datetime-local"
                                required
                            />
                            <InputError
                                :message="formulario.errors.fecha_hora_salida"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label for="viaje-llegada">Llegada</Label>
                            <Input
                                id="viaje-llegada"
                                v-model="formulario.fecha_hora_llegada"
                                type="datetime-local"
                            />
                            <InputError
                                :message="formulario.errors.fecha_hora_llegada"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label for="viaje-capacidad"
                                >Capacidad total *</Label
                            >
                            <Input
                                id="viaje-capacidad"
                                v-model="formulario.capacidad_total"
                                type="number"
                                min="1"
                                required
                            />
                            <InputError
                                :message="formulario.errors.capacidad_total"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label for="viaje-precio"
                                >Precio base (USD) *</Label
                            >
                            <Input
                                id="viaje-precio"
                                v-model="formulario.precio_base"
                                type="number"
                                step="0.01"
                                min="0"
                                required
                            />
                            <InputError
                                :message="formulario.errors.precio_base"
                            />
                        </div>

                        <template v-if="viajeEnEdicion">
                            <div class="grid gap-2">
                                <Label for="viaje-asientos"
                                    >Asientos disponibles *</Label
                                >
                                <Input
                                    id="viaje-asientos"
                                    v-model="formulario.asientos_disponibles"
                                    type="number"
                                    min="0"
                                    required
                                />
                                <InputError
                                    :message="
                                        formulario.errors.asientos_disponibles
                                    "
                                />
                            </div>

                            <div class="grid gap-2">
                                <Label>Estado</Label>
                                <Select v-model="formulario.estado_viaje">
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="estado in estados"
                                            :key="estado"
                                            :value="estado"
                                        >
                                            {{ estado }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError
                                    :message="formulario.errors.estado_viaje"
                                />
                            </div>
                        </template>
                    </div>

                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button type="button" variant="secondary"
                                >Cancelar</Button
                            >
                        </DialogClose>
                        <Button
                            type="submit"
                            :disabled="
                                formulario.processing || !formulario.id_ruta
                            "
                            data-test="guardar-viaje"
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

        <!-- Diálogo de confirmación para eliminar un viaje -->
        <Dialog v-model:open="dialogoEliminarAbierto">
            <DialogContent>
                <DialogHeader class="space-y-3">
                    <DialogTitle>¿Eliminar este viaje?</DialogTitle>
                    <DialogDescription>
                        Se eliminará el viaje del
                        <strong class="text-foreground">{{
                            formatearFechaHora(
                                viajeParaEliminar?.fecha_hora_salida ?? null,
                            )
                        }}</strong
                        >. No es posible si tiene reservas asociadas.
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
                        data-test="confirmar-eliminar-viaje"
                        @click="confirmarEliminacion"
                    >
                        {{ eliminando ? 'Eliminando...' : 'Eliminar' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
