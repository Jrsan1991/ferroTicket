<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Ban,
    Check,
    Eye,
    Globe,
    MapPin,
    Pencil,
    Plus,
    Search,
    Trash2,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    destroy,
    index,
    show,
    store,
    update,
} from '@/actions/App/Http/Controllers/AtractivoTuristicoController';
import EstadoAtractivoBadge from '@/components/EstadoAtractivoBadge.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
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
import { index as vitrina } from '@/routes/catalogo';
import type {
    AtractivoDetalle,
    EstadoAtractivo,
    PermisosAtractivos,
    RutaOpcion,
    UsuarioOpcion,
} from '@/types';

type Props = {
    atractivos: AtractivoDetalle[];
    rutas: RutaOpcion[];
    usuarios: UsuarioOpcion[];
    maxImagenes: number;
    permisos: PermisosAtractivos;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Atractivos', href: index() }],
    },
});

const busqueda = ref('');
const filtroRuta = ref<string>('TODAS');
const filtroEstado = ref<string>('TODOS');
const ESTADOS: EstadoAtractivo[] = ['Pendiente', 'Autorizado', 'Inactivo'];
const atractivoEnEdicion = ref<AtractivoDetalle | null>(null);
const atractivoParaEliminar = ref<AtractivoDetalle | null>(null);
const dialogoFormularioAbierto = ref(false);
const dialogoEliminarAbierto = ref(false);
const eliminando = ref(false);

const SIN_RESPONSABLE = 'NINGUNO';

const formulario = useForm({
    id_ruta: '',
    id_usuario: SIN_RESPONSABLE,
    nombre_emprendimiento: '',
    categoria: '',
    descripcion: '',
    ubicacion: '',
    horario: '',
    estado: 'Pendiente' as EstadoAtractivo,
    imagenes: [] as File[],
    eliminar_imagenes: [] as string[],
});

const gestiona = computed(
    () =>
        props.permisos.crear ||
        props.permisos.editar ||
        props.permisos.eliminar ||
        props.permisos.acreditar,
);

// Fotos ya guardadas del atractivo en edición, con su nombre de archivo.
const fotosGuardadas = computed(() =>
    (atractivoEnEdicion.value?.imagenes ?? []).map((archivo, posicion) => ({
        archivo,
        url: atractivoEnEdicion.value?.imagenes_urls[posicion] ?? '',
    })),
);

const erroresImagenes = computed(() => [
    ...new Set(
        Object.entries(formulario.errors as Record<string, string>)
            .filter(([campo]) => campo.startsWith('imagenes'))
            .map(([, mensaje]) => mensaje),
    ),
]);

function elegirImagenes(evento: Event): void {
    formulario.imagenes = [
        ...((evento.target as HTMLInputElement).files ?? []),
    ];
}

function alternarFoto(archivo: string): void {
    formulario.eliminar_imagenes = formulario.eliminar_imagenes.includes(
        archivo,
    )
        ? formulario.eliminar_imagenes.filter((otro) => otro !== archivo)
        : [...formulario.eliminar_imagenes, archivo];
}

// Aprueba, desactiva o devuelve a revisión sin abrir el formulario.
function cambiarEstado(
    atractivo: AtractivoDetalle,
    estado: EstadoAtractivo,
): void {
    router.patch(
        update.url(atractivo.id_atractivo),
        { estado },
        { preserveScroll: true },
    );
}

// Filtra los atractivos por texto y ruta seleccionada.
const atractivosFiltrados = computed(() => {
    const termino = busqueda.value.trim().toLowerCase();

    return props.atractivos.filter((atractivo) => {
        if (
            filtroRuta.value !== 'TODAS' &&
            String(atractivo.id_ruta) !== filtroRuta.value
        ) {
            return false;
        }

        if (
            filtroEstado.value !== 'TODOS' &&
            atractivo.estado !== filtroEstado.value
        ) {
            return false;
        }

        if (!termino) {
            return true;
        }

        return [
            atractivo.nombre_emprendimiento,
            atractivo.categoria,
            atractivo.descripcion,
        ].some((campo) => campo.toLowerCase().includes(termino));
    });
});

const busquedaResponsable = ref('');

// Obtiene el usuario elegido como responsable, si existe.
const responsableSeleccionado = computed(
    () =>
        props.usuarios.find(
            (usuario) => String(usuario.id_usuario) === formulario.id_usuario,
        ) ?? null,
);

// Sugiere hasta 8 usuarios cuyo nombre o apellido coincide con lo escrito.
const sugerenciasResponsable = computed(() => {
    const termino = busquedaResponsable.value.trim().toLowerCase();

    return props.usuarios
        .filter((usuario) =>
            `${usuario.nombre} ${usuario.apellido}`
                .toLowerCase()
                .includes(termino),
        )
        .slice(0, 8);
});

// Asigna el usuario elegido como responsable y limpia la búsqueda.
function seleccionarResponsable(usuario: UsuarioOpcion): void {
    formulario.id_usuario = String(usuario.id_usuario);
    busquedaResponsable.value = '';
}

// Quita el responsable actual para poder buscar otro.
function quitarResponsable(): void {
    formulario.id_usuario = SIN_RESPONSABLE;
}

// Abre el formulario vacío para registrar un nuevo atractivo.
function abrirCreacion(): void {
    atractivoEnEdicion.value = null;
    busquedaResponsable.value = '';
    formulario.reset();
    formulario.clearErrors();
    dialogoFormularioAbierto.value = true;
}

// Abre el formulario precargado con los datos del atractivo seleccionado.
function abrirEdicion(atractivo: AtractivoDetalle): void {
    atractivoEnEdicion.value = atractivo;
    busquedaResponsable.value = '';
    formulario.clearErrors();
    formulario.id_ruta = String(atractivo.id_ruta);
    formulario.id_usuario = atractivo.id_usuario
        ? String(atractivo.id_usuario)
        : SIN_RESPONSABLE;
    formulario.nombre_emprendimiento = atractivo.nombre_emprendimiento;
    formulario.categoria = atractivo.categoria;
    formulario.descripcion = atractivo.descripcion;
    formulario.ubicacion = atractivo.ubicacion ?? '';
    formulario.horario = atractivo.horario ?? '';
    formulario.estado = atractivo.estado;
    formulario.imagenes = [];
    formulario.eliminar_imagenes = [];
    dialogoFormularioAbierto.value = true;
}

// Envía el formulario para crear o actualizar el atractivo según corresponda.
function guardar(): void {
    const edicion = atractivoEnEdicion.value;
    // Los archivos solo viajan en una petición POST; al editar se indica el método real.
    const url = edicion ? update.url(edicion.id_atractivo) : store.url();

    formulario
        .transform((datos) => {
            const {
                estado,
                imagenes,
                eliminar_imagenes: quitar,
                id_usuario: responsable,
                ...base
            } = datos;

            return {
                ...base,
                id_usuario:
                    responsable === SIN_RESPONSABLE ? null : responsable,
                // Solo se envía el estado si el usuario puede modificarlo.
                ...(props.permisos.acreditar ? { estado } : {}),
                ...(imagenes.length ? { imagenes } : {}),
                ...(quitar.length ? { eliminar_imagenes: quitar } : {}),
                ...(edicion ? { _method: 'put' } : {}),
            };
        })
        .post(url, {
            preserveScroll: true,
            onSuccess: () => {
                dialogoFormularioAbierto.value = false;
            },
        });
}

// Abre el diálogo de confirmación para eliminar el atractivo.
function solicitarEliminacion(atractivo: AtractivoDetalle): void {
    atractivoParaEliminar.value = atractivo;
    dialogoEliminarAbierto.value = true;
}

// Elimina el atractivo seleccionado y cierra el diálogo al terminar.
function confirmarEliminacion(): void {
    if (!atractivoParaEliminar.value) {
        return;
    }

    eliminando.value = true;

    useForm({}).submit(destroy(atractivoParaEliminar.value.id_atractivo), {
        preserveScroll: true,
        onFinish: () => {
            eliminando.value = false;
            dialogoEliminarAbierto.value = false;
            atractivoParaEliminar.value = null;
        },
    });
}
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
        <Head title="Atractivos turísticos" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                title="Atractivos turísticos"
                description="Emprendimientos y puntos de interés a lo largo de las rutas ferroviarias."
            />

            <div class="flex flex-wrap gap-2">
                <Button variant="outline" as-child>
                    <Link :href="vitrina()">
                        <Globe class="size-4" />
                        <span>Ver vitrina pública</span>
                    </Link>
                </Button>
                <Button
                    v-if="permisos.crear"
                    data-test="nuevo-atractivo"
                    @click="abrirCreacion"
                >
                    <Plus class="size-4" />
                    <span>Nuevo atractivo</span>
                </Button>
            </div>
        </div>

        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
            <div class="relative w-full sm:w-80">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    v-model="busqueda"
                    type="search"
                    placeholder="Buscar nombre, categoría o descripción..."
                    class="pl-9"
                    data-test="buscar-atractivos-input"
                />
            </div>

            <Select v-model="filtroRuta">
                <SelectTrigger
                    class="w-full sm:w-64"
                    aria-label="Filtrar por ruta"
                >
                    <SelectValue placeholder="Ruta" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="TODAS">Todas las rutas</SelectItem>
                    <SelectItem
                        v-for="ruta in rutas"
                        :key="ruta.id_ruta"
                        :value="String(ruta.id_ruta)"
                    >
                        {{ ruta.nombre }}
                    </SelectItem>
                </SelectContent>
            </Select>

            <Select v-if="gestiona" v-model="filtroEstado">
                <SelectTrigger
                    class="w-full sm:w-48"
                    aria-label="Filtrar por estado"
                >
                    <SelectValue placeholder="Estado" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="TODOS">Todos los estados</SelectItem>
                    <SelectItem
                        v-for="estado in ESTADOS"
                        :key="estado"
                        :value="estado"
                    >
                        {{ estado }}
                    </SelectItem>
                </SelectContent>
            </Select>

            <span class="text-sm text-muted-foreground">
                {{ atractivosFiltrados.length }} de {{ atractivos.length }}
            </span>
        </div>

        <div
            v-if="atractivosFiltrados.length === 0"
            class="flex flex-col items-center justify-center gap-3 rounded-xl border px-6 py-14 text-center"
        >
            <div
                class="flex size-12 items-center justify-center rounded-full bg-muted"
            >
                <MapPin class="size-6 text-muted-foreground" />
            </div>
            <p class="font-medium text-foreground">
                {{
                    atractivos.length === 0
                        ? 'Aún no hay atractivos registrados'
                        : 'No se encontraron atractivos con esos filtros'
                }}
            </p>
        </div>

        <div v-else class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <Card
                v-for="atractivo in atractivosFiltrados"
                :key="atractivo.id_atractivo"
                class="flex flex-col overflow-hidden"
                :class="{ 'pt-0': atractivo.imagenes_urls.length }"
                :data-test="`tarjeta-atractivo-${atractivo.id_atractivo}`"
            >
                <img
                    v-if="atractivo.imagenes_urls.length"
                    :src="atractivo.imagenes_urls[0]"
                    :alt="`Foto de ${atractivo.nombre_emprendimiento}`"
                    class="h-36 w-full object-cover"
                    loading="lazy"
                />
                <CardHeader>
                    <div class="flex items-start justify-between gap-2">
                        <CardTitle class="text-base">
                            {{ atractivo.nombre_emprendimiento }}
                        </CardTitle>
                        <EstadoAtractivoBadge :estado="atractivo.estado" />
                    </div>
                    <CardDescription>
                        {{ atractivo.categoria }}
                        <template v-if="atractivo.ruta">
                            · {{ atractivo.ruta.nombre }}
                        </template>
                        <template v-if="atractivo.usuario">
                            · Resp.: {{ atractivo.usuario.nombre }}
                            {{ atractivo.usuario.apellido }}
                        </template>
                    </CardDescription>
                </CardHeader>
                <CardContent class="flex-1">
                    <p class="line-clamp-3 text-sm text-muted-foreground">
                        {{ atractivo.descripcion }}
                    </p>
                </CardContent>
                <CardFooter class="flex flex-wrap justify-end gap-2">
                    <Button variant="outline" size="sm" as-child>
                        <Link
                            :href="show(atractivo.id_atractivo)"
                            prefetch
                            :data-test="`ver-atractivo-${atractivo.id_atractivo}`"
                        >
                            <Eye class="size-3.5" />
                            <span>Ver</span>
                        </Link>
                    </Button>
                    <Button
                        v-if="
                            permisos.acreditar &&
                            permisos.editar &&
                            atractivo.estado !== 'Autorizado'
                        "
                        size="sm"
                        :data-test="`aprobar-atractivo-${atractivo.id_atractivo}`"
                        @click="cambiarEstado(atractivo, 'Autorizado')"
                    >
                        <Check class="size-3.5" />
                        <span>Aprobar</span>
                    </Button>
                    <Button
                        v-if="
                            permisos.acreditar &&
                            permisos.editar &&
                            atractivo.estado !== 'Inactivo'
                        "
                        variant="outline"
                        size="sm"
                        :data-test="`desactivar-atractivo-${atractivo.id_atractivo}`"
                        @click="cambiarEstado(atractivo, 'Inactivo')"
                    >
                        <Ban class="size-3.5" />
                        <span>Desactivar</span>
                    </Button>
                    <Button
                        v-if="permisos.editar"
                        variant="outline"
                        size="sm"
                        :data-test="`editar-atractivo-${atractivo.id_atractivo}`"
                        @click="abrirEdicion(atractivo)"
                    >
                        <Pencil class="size-3.5" />
                        <span>Editar</span>
                    </Button>
                    <Button
                        v-if="permisos.eliminar"
                        variant="destructive"
                        size="sm"
                        :data-test="`eliminar-atractivo-${atractivo.id_atractivo}`"
                        @click="solicitarEliminacion(atractivo)"
                    >
                        <Trash2 class="size-3.5" />
                        <span>Eliminar</span>
                    </Button>
                </CardFooter>
            </Card>
        </div>

        <!-- Diálogo para crear o editar un atractivo -->
        <Dialog v-model:open="dialogoFormularioAbierto">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <form class="space-y-6" @submit.prevent="guardar">
                    <DialogHeader class="space-y-2">
                        <DialogTitle>
                            {{
                                atractivoEnEdicion
                                    ? 'Editar atractivo'
                                    : 'Nuevo atractivo'
                            }}
                        </DialogTitle>
                        <DialogDescription>
                            Registra el emprendimiento y la ruta en la que se
                            encuentra.
                        </DialogDescription>
                    </DialogHeader>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="atractivo-nombre">Nombre *</Label>
                            <Input
                                id="atractivo-nombre"
                                v-model="formulario.nombre_emprendimiento"
                                required
                                maxlength="120"
                            />
                            <InputError
                                :message="
                                    formulario.errors.nombre_emprendimiento
                                "
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label for="atractivo-categoria">Categoría *</Label>
                            <Input
                                id="atractivo-categoria"
                                v-model="formulario.categoria"
                                required
                                maxlength="50"
                                placeholder="Ej. Gastronomía"
                            />
                            <InputError
                                :message="formulario.errors.categoria"
                            />
                        </div>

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
                                        {{ ruta.nombre }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="formulario.errors.id_ruta" />
                        </div>

                        <div class="grid gap-2 sm:col-span-2">
                            <Label for="atractivo-responsable"
                                >Responsable</Label
                            >

                            <div
                                v-if="responsableSeleccionado"
                                class="flex items-center justify-between rounded-md border px-3 py-2 text-sm"
                                data-test="responsable-seleccionado"
                            >
                                <span>
                                    {{ responsableSeleccionado.apellido }}
                                    {{ responsableSeleccionado.nombre }}
                                </span>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    aria-label="Quitar responsable"
                                    @click="quitarResponsable"
                                >
                                    <X class="size-3.5" />
                                </Button>
                            </div>

                            <template v-else>
                                <Input
                                    id="atractivo-responsable"
                                    v-model="busquedaResponsable"
                                    type="search"
                                    autocomplete="off"
                                    placeholder="Escribe un nombre o apellido (opcional)"
                                    data-test="buscar-responsable"
                                />
                                <ul
                                    v-if="busquedaResponsable.trim()"
                                    class="max-h-44 divide-y overflow-y-auto rounded-md border text-sm"
                                >
                                    <li
                                        v-for="usuario in sugerenciasResponsable"
                                        :key="usuario.id_usuario"
                                    >
                                        <button
                                            type="button"
                                            class="w-full px-3 py-2 text-left hover:bg-muted"
                                            @click="
                                                seleccionarResponsable(usuario)
                                            "
                                        >
                                            {{ usuario.apellido }}
                                            {{ usuario.nombre }}
                                        </button>
                                    </li>
                                    <li
                                        v-if="
                                            sugerenciasResponsable.length === 0
                                        "
                                        class="px-3 py-2 text-muted-foreground"
                                    >
                                        Sin coincidencias
                                    </li>
                                </ul>
                            </template>

                            <InputError
                                :message="formulario.errors.id_usuario"
                            />
                        </div>

                        <div class="grid gap-2 sm:col-span-2">
                            <Label for="atractivo-descripcion"
                                >Descripción *</Label
                            >
                            <textarea
                                id="atractivo-descripcion"
                                v-model="formulario.descripcion"
                                required
                                rows="4"
                                class="min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            />
                            <InputError
                                :message="formulario.errors.descripcion"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label for="atractivo-ubicacion">Ubicación</Label>
                            <Input
                                id="atractivo-ubicacion"
                                v-model="formulario.ubicacion"
                                maxlength="160"
                                placeholder="Ej. Plaza central de Salinas"
                            />
                            <InputError
                                :message="formulario.errors.ubicacion"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label for="atractivo-horario">Horario</Label>
                            <Input
                                id="atractivo-horario"
                                v-model="formulario.horario"
                                maxlength="160"
                                placeholder="Ej. Sábados y domingos, 09:00 a 17:00"
                            />
                            <InputError :message="formulario.errors.horario" />
                        </div>

                        <div class="grid gap-2 sm:col-span-2">
                            <Label for="atractivo-imagenes">Fotos</Label>
                            <ul
                                v-if="fotosGuardadas.length"
                                class="flex flex-wrap gap-3"
                            >
                                <li
                                    v-for="foto in fotosGuardadas"
                                    :key="foto.archivo"
                                    class="flex flex-col items-center gap-1"
                                >
                                    <img
                                        :src="foto.url"
                                        alt="Foto guardada"
                                        class="size-20 rounded-md object-cover"
                                        :class="{
                                            'opacity-30':
                                                formulario.eliminar_imagenes.includes(
                                                    foto.archivo,
                                                ),
                                        }"
                                    />
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        @click="alternarFoto(foto.archivo)"
                                    >
                                        {{
                                            formulario.eliminar_imagenes.includes(
                                                foto.archivo,
                                            )
                                                ? 'Conservar'
                                                : 'Quitar'
                                        }}
                                    </Button>
                                </li>
                            </ul>
                            <Input
                                id="atractivo-imagenes"
                                type="file"
                                multiple
                                accept="image/jpeg,image/png,image/webp"
                                data-test="subir-imagenes"
                                @change="elegirImagenes"
                            />
                            <p class="text-xs text-muted-foreground">
                                JPG, PNG o WebP de hasta 1,5 MB. Máximo
                                {{ maxImagenes }} fotos.
                            </p>
                            <InputError
                                v-for="error in erroresImagenes"
                                :key="error"
                                :message="error"
                            />
                        </div>

                        <div
                            v-if="permisos.acreditar"
                            class="grid gap-2 sm:col-span-2"
                        >
                            <Label>Estado</Label>
                            <Select v-model="formulario.estado">
                                <SelectTrigger data-test="select-estado">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="estado in ESTADOS"
                                        :key="estado"
                                        :value="estado"
                                    >
                                        {{ estado }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <p class="text-xs text-muted-foreground">
                                Solo los autorizados aparecen en la vitrina
                                pública.
                            </p>
                            <InputError :message="formulario.errors.estado" />
                        </div>
                        <p
                            v-else
                            class="text-sm text-muted-foreground sm:col-span-2"
                        >
                            Los cambios quedan pendientes hasta que se aprueben.
                        </p>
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
                            data-test="guardar-atractivo"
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

        <!-- Diálogo de confirmación para eliminar un atractivo -->
        <Dialog v-model:open="dialogoEliminarAbierto">
            <DialogContent>
                <DialogHeader class="space-y-3">
                    <DialogTitle>¿Eliminar este atractivo?</DialogTitle>
                    <DialogDescription>
                        Se eliminará
                        <strong class="text-foreground">{{
                            atractivoParaEliminar?.nombre_emprendimiento
                        }}</strong
                        >. Esta acción no se puede deshacer.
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
                        data-test="confirmar-eliminar-atractivo"
                        @click="confirmarEliminacion"
                    >
                        {{ eliminando ? 'Eliminando...' : 'Eliminar' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
