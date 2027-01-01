<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Eye, Pencil, Plus, Search, ShieldAlert, Trash2 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import {
    destroy,
    index,
    show,
    store,
    update,
} from '@/actions/App/Http/Controllers/IncidenciaOperativaController';
import Heading from '@/components/Heading.vue';
import CamposContingencia from '@/components/incidencias/CamposContingencia.vue';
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
import { clasesGravedad, etiquetaContingencia } from '@/lib/incidencias';
import type {
    EstadoIncidencia,
    GravedadIncidencia,
    Incidencia,
    PermisosIncidencias,
    TipoContingencia,
    ViajeDetalle,
} from '@/types';

type Props = {
    incidencias: Incidencia[];
    viajes: ViajeDetalle[];
    tipos: string[];
    gravedades: GravedadIncidencia[];
    estados: EstadoIncidencia[];
    permisos: PermisosIncidencias;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Incidencias', href: index() }],
    },
});

const SIN_VIAJE = 'NINGUNO';

const busqueda = ref('');
const filtroEstado = ref<'TODOS' | EstadoIncidencia>('TODOS');
const incidenciaEnEdicion = ref<Incidencia | null>(null);
const incidenciaParaEliminar = ref<Incidencia | null>(null);
const dialogoFormularioAbierto = ref(false);
const dialogoEliminarAbierto = ref(false);
const eliminando = ref(false);

const formulario = useForm({
    id_viaje: SIN_VIAJE,
    tipo_incidencia: '',
    descripcion: '',
    nivel_gravedad: 'Media',
    estado_incidencia: 'Abierta',
    tipo_contingencia: 'Novedad' as TipoContingencia,
    minutos_retraso: '' as string | number,
    notificar_pasajeros: false,
    acciones: '',
});

// Filtra las incidencias por texto, tipo y estado seleccionado.
const incidenciasFiltradas = computed(() => {
    const termino = busqueda.value.trim().toLowerCase();

    return props.incidencias.filter((incidencia) => {
        if (
            filtroEstado.value !== 'TODOS' &&
            incidencia.estado_incidencia !== filtroEstado.value
        ) {
            return false;
        }

        if (!termino) {
            return true;
        }

        return [incidencia.tipo_incidencia, incidencia.descripcion].some(
            (campo) => campo.toLowerCase().includes(termino),
        );
    });
});

// Devuelve las clases visuales según el estado de la incidencia.
function clasesEstado(estado: EstadoIncidencia): string {
    switch (estado) {
        case 'Abierta':
            return 'border-red-200 bg-red-50 text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300';
        case 'En atencion':
            return 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300';
        case 'Resuelta':
            return 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300';
    }
}

// Formatea una fecha ISO en formato legible en español.
function formatearFechaHora(fecha: string): string {
    return new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(fecha));
}

// Describe un viaje por su trayecto y fecha de salida.
function etiquetaViaje(viaje: ViajeDetalle): string {
    return `${viaje.ruta?.estacion_origen} → ${viaje.ruta?.estacion_destino} · ${formatearFechaHora(viaje.fecha_hora_salida)}`;
}

// Sin viaje no hay salida a la que aplicar una contingencia.
watch(
    () => formulario.id_viaje,
    (viaje) => {
        if (viaje === SIN_VIAJE) {
            formulario.tipo_contingencia = 'Novedad';
            formulario.notificar_pasajeros = false;
        }
    },
);

// Abre el formulario vacío para reportar una nueva incidencia.
function abrirCreacion(): void {
    incidenciaEnEdicion.value = null;
    formulario.reset();
    formulario.clearErrors();
    dialogoFormularioAbierto.value = true;
}

// Abre el formulario precargado con los datos de la incidencia seleccionada.
function abrirEdicion(incidencia: Incidencia): void {
    incidenciaEnEdicion.value = incidencia;
    formulario.clearErrors();
    formulario.id_viaje = incidencia.id_viaje
        ? String(incidencia.id_viaje)
        : SIN_VIAJE;
    formulario.tipo_incidencia = incidencia.tipo_incidencia;
    formulario.descripcion = incidencia.descripcion;
    formulario.nivel_gravedad = incidencia.nivel_gravedad;
    formulario.estado_incidencia = incidencia.estado_incidencia;
    formulario.acciones = incidencia.acciones ?? '';
    dialogoFormularioAbierto.value = true;
}

// Envía el formulario para reportar o actualizar la incidencia según corresponda.
function guardar(): void {
    const edicion = incidenciaEnEdicion.value;
    const destino = edicion ? update(edicion.id_incidencia) : store();

    formulario
        .transform((datos) => {
            const {
                estado_incidencia: estado,
                tipo_contingencia: contingencia,
                minutos_retraso: minutos,
                notificar_pasajeros: notificar,
                ...resto
            } = datos;
            const base = {
                ...resto,
                id_viaje: datos.id_viaje === SIN_VIAJE ? null : datos.id_viaje,
            };

            // La contingencia se aplica al reportar; después solo se le hace seguimiento.
            return edicion
                ? { ...base, estado_incidencia: estado }
                : {
                      ...base,
                      tipo_contingencia: contingencia,
                      minutos_retraso:
                          contingencia === 'Retraso' ? minutos : null,
                      notificar_pasajeros: notificar,
                  };
        })
        .submit(destino, {
            preserveScroll: true,
            onSuccess: () => {
                dialogoFormularioAbierto.value = false;
            },
        });
}

// Abre el diálogo de confirmación para eliminar la incidencia.
function solicitarEliminacion(incidencia: Incidencia): void {
    incidenciaParaEliminar.value = incidencia;
    dialogoEliminarAbierto.value = true;
}

// Elimina la incidencia seleccionada y cierra el diálogo al terminar.
function confirmarEliminacion(): void {
    if (!incidenciaParaEliminar.value) {
        return;
    }

    eliminando.value = true;

    useForm({}).submit(destroy(incidenciaParaEliminar.value.id_incidencia), {
        preserveScroll: true,
        onFinish: () => {
            eliminando.value = false;
            dialogoEliminarAbierto.value = false;
            incidenciaParaEliminar.value = null;
        },
    });
}
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
        <Head title="Incidencias" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                title="Incidencias operativas"
                description="Reporte y seguimiento de eventos que afectan la operación de los viajes."
            />

            <Button
                v-if="permisos.crear"
                data-test="nueva-incidencia"
                @click="abrirCreacion"
            >
                <Plus class="size-4" />
                <span>Reportar incidencia</span>
            </Button>
        </div>

        <Card>
            <CardHeader class="border-b pb-4">
                <div
                    class="flex flex-col justify-between gap-4 md:flex-row md:items-center"
                >
                    <div>
                        <CardTitle class="text-base"
                            >Listado de incidencias</CardTitle
                        >
                        <CardDescription>
                            Mostrando {{ incidenciasFiltradas.length }} de
                            {{ incidencias.length }} incidencias
                        </CardDescription>
                    </div>

                    <div
                        class="flex flex-col gap-3 sm:flex-row sm:items-center"
                    >
                        <div class="relative w-full sm:w-64">
                            <Search
                                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <Input
                                v-model="busqueda"
                                type="search"
                                placeholder="Buscar tipo o descripción..."
                                class="pl-9"
                                data-test="buscar-incidencias-input"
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
                    v-if="incidenciasFiltradas.length === 0"
                    class="flex flex-col items-center justify-center gap-3 px-6 py-14 text-center"
                >
                    <div
                        class="flex size-12 items-center justify-center rounded-full bg-muted"
                    >
                        <ShieldAlert class="size-6 text-muted-foreground" />
                    </div>
                    <p class="font-medium text-foreground">
                        {{
                            incidencias.length === 0
                                ? 'No hay incidencias reportadas'
                                : 'No se encontraron incidencias con esos filtros'
                        }}
                    </p>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-b bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="px-4 py-3">Incidencia</th>
                                <th class="px-4 py-3">Viaje</th>
                                <th class="px-4 py-3">Gravedad</th>
                                <th class="px-4 py-3">Estado</th>
                                <th class="px-4 py-3">Reportada</th>
                                <th class="px-4 py-3 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="incidencia in incidenciasFiltradas"
                                :key="incidencia.id_incidencia"
                                class="transition-colors hover:bg-muted/30"
                                :data-test="`fila-incidencia-${incidencia.id_incidencia}`"
                            >
                                <td class="px-4 py-3.5 align-middle">
                                    <div
                                        class="flex flex-wrap items-center gap-2 font-medium text-foreground"
                                    >
                                        {{ incidencia.tipo_incidencia }}
                                        <Badge
                                            v-if="
                                                etiquetaContingencia(incidencia)
                                            "
                                            variant="destructive"
                                        >
                                            {{
                                                etiquetaContingencia(incidencia)
                                            }}
                                        </Badge>
                                    </div>
                                    <div
                                        class="mt-0.5 line-clamp-1 max-w-xs text-xs text-muted-foreground"
                                    >
                                        {{ incidencia.descripcion }}
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 align-middle text-xs">
                                    <template v-if="incidencia.viaje?.ruta">
                                        {{
                                            incidencia.viaje.ruta
                                                .estacion_origen
                                        }}
                                        →
                                        {{
                                            incidencia.viaje.ruta
                                                .estacion_destino
                                        }}
                                    </template>
                                    <span v-else class="text-muted-foreground"
                                        >Sin viaje</span
                                    >
                                </td>
                                <td class="px-4 py-3.5 align-middle">
                                    <Badge
                                        variant="outline"
                                        :class="
                                            clasesGravedad(
                                                incidencia.nivel_gravedad,
                                            )
                                        "
                                    >
                                        {{ incidencia.nivel_gravedad }}
                                    </Badge>
                                </td>
                                <td class="px-4 py-3.5 align-middle">
                                    <Badge
                                        variant="outline"
                                        :class="
                                            clasesEstado(
                                                incidencia.estado_incidencia,
                                            )
                                        "
                                    >
                                        {{ incidencia.estado_incidencia }}
                                    </Badge>
                                </td>
                                <td
                                    class="px-4 py-3.5 align-middle text-xs whitespace-nowrap text-muted-foreground"
                                >
                                    {{
                                        formatearFechaHora(
                                            incidencia.fecha_reporte,
                                        )
                                    }}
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
                                                :href="
                                                    show(
                                                        incidencia.id_incidencia,
                                                    )
                                                "
                                                prefetch
                                                :data-test="`ver-incidencia-${incidencia.id_incidencia}`"
                                            >
                                                <Eye class="size-3.5" />
                                                <span>Ver</span>
                                            </Link>
                                        </Button>
                                        <Button
                                            v-if="permisos.editar"
                                            variant="outline"
                                            size="sm"
                                            :data-test="`editar-incidencia-${incidencia.id_incidencia}`"
                                            @click="abrirEdicion(incidencia)"
                                        >
                                            <Pencil class="size-3.5" />
                                            <span>Editar</span>
                                        </Button>
                                        <Button
                                            v-if="permisos.eliminar"
                                            variant="destructive"
                                            size="sm"
                                            :data-test="`eliminar-incidencia-${incidencia.id_incidencia}`"
                                            @click="
                                                solicitarEliminacion(incidencia)
                                            "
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

        <!-- Diálogo para reportar o editar una incidencia -->
        <Dialog v-model:open="dialogoFormularioAbierto">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <form class="space-y-6" @submit.prevent="guardar">
                    <DialogHeader class="space-y-2">
                        <DialogTitle>
                            {{
                                incidenciaEnEdicion
                                    ? 'Editar incidencia'
                                    : 'Reportar incidencia'
                            }}
                        </DialogTitle>
                        <DialogDescription>
                            Al marcarla como resuelta se registra la fecha de
                            resolución.
                        </DialogDescription>
                    </DialogHeader>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2 sm:col-span-2">
                            <Label>Viaje afectado</Label>
                            <Select v-model="formulario.id_viaje">
                                <SelectTrigger data-test="select-viaje">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem :value="SIN_VIAJE"
                                        >Sin viaje asociado</SelectItem
                                    >
                                    <SelectItem
                                        v-for="viaje in viajes"
                                        :key="viaje.id_viaje"
                                        :value="String(viaje.id_viaje)"
                                    >
                                        {{ etiquetaViaje(viaje) }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="formulario.errors.id_viaje" />
                        </div>

                        <CamposContingencia
                            v-if="
                                !incidenciaEnEdicion &&
                                formulario.id_viaje !== SIN_VIAJE
                            "
                            v-model:tipo="formulario.tipo_contingencia"
                            v-model:minutos="formulario.minutos_retraso"
                            v-model:notificar="formulario.notificar_pasajeros"
                            :permisos="permisos"
                            :errores="formulario.errors"
                        />

                        <div class="grid gap-2">
                            <Label>Tipo *</Label>
                            <Select v-model="formulario.tipo_incidencia">
                                <SelectTrigger data-test="select-tipo">
                                    <SelectValue
                                        placeholder="Selecciona un tipo"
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
                                <SelectTrigger>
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
                            <InputError
                                :message="formulario.errors.nivel_gravedad"
                            />
                        </div>

                        <div
                            v-if="incidenciaEnEdicion"
                            class="grid gap-2 sm:col-span-2"
                        >
                            <Label>Estado</Label>
                            <Select v-model="formulario.estado_incidencia">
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
                                :message="formulario.errors.estado_incidencia"
                            />
                        </div>

                        <div class="grid gap-2 sm:col-span-2">
                            <Label for="incidencia-descripcion"
                                >Descripción *</Label
                            >
                            <textarea
                                id="incidencia-descripcion"
                                v-model="formulario.descripcion"
                                required
                                rows="4"
                                class="min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            />
                            <InputError
                                :message="formulario.errors.descripcion"
                            />
                        </div>

                        <div class="grid gap-2 sm:col-span-2">
                            <Label for="incidencia-acciones"
                                >Acciones de contingencia</Label
                            >
                            <textarea
                                id="incidencia-acciones"
                                v-model="formulario.acciones"
                                rows="2"
                                class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            />
                            <InputError :message="formulario.errors.acciones" />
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
                            :disabled="
                                formulario.processing ||
                                !formulario.tipo_incidencia
                            "
                            data-test="guardar-incidencia"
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

        <!-- Diálogo de confirmación para eliminar una incidencia -->
        <Dialog v-model:open="dialogoEliminarAbierto">
            <DialogContent>
                <DialogHeader class="space-y-3">
                    <DialogTitle>¿Eliminar esta incidencia?</DialogTitle>
                    <DialogDescription>
                        Se eliminará la incidencia de tipo
                        <strong class="text-foreground">{{
                            incidenciaParaEliminar?.tipo_incidencia
                        }}</strong
                        >. Esta acción queda registrada en la bitácora.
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
                        data-test="confirmar-eliminar-incidencia"
                        @click="confirmarEliminacion"
                    >
                        {{ eliminando ? 'Eliminando...' : 'Eliminar' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
