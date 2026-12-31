<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    Grid3x3,
    Pencil,
    Plus,
    Search,
    ShieldCheck,
    Trash2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { edit as matriz } from '@/actions/App/Http/Controllers/MatrizPermisoController';
import {
    destroy,
    index,
    store,
    update,
} from '@/actions/App/Http/Controllers/RolController';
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
import { Checkbox } from '@/components/ui/checkbox';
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
import type { RolGestionado } from '@/types';

type Props = {
    roles: RolGestionado[];
    permisosDisponibles: string[];
    puedeGestionar: boolean;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Roles',
                href: index(),
            },
        ],
    },
});

const busqueda = ref('');
const rolEnEdicion = ref<RolGestionado | null>(null);
const rolParaEliminar = ref<RolGestionado | null>(null);
const dialogoFormularioAbierto = ref(false);
const dialogoEliminarAbierto = ref(false);
const eliminando = ref(false);

const formulario = useForm({
    nombre: '',
    tipo_rol: '',
    descripcion: '',
    permisos: [] as string[],
});

// Filtra los roles por nombre, tipo o descripción.
const rolesFiltrados = computed(() => {
    const termino = busqueda.value.trim().toLowerCase();

    if (!termino) {
        return props.roles;
    }

    return props.roles.filter((rol) =>
        [rol.nombre, rol.tipo_rol, rol.descripcion ?? ''].some((campo) =>
            campo.toLowerCase().includes(termino),
        ),
    );
});

// Agrupa el catálogo de permisos por módulo (prefijo antes del punto).
const permisosPorModulo = computed(() => {
    const grupos: Record<string, string[]> = {};

    for (const permiso of props.permisosDisponibles) {
        const [modulo] = permiso.split('.');
        (grupos[modulo] ??= []).push(permiso);
    }

    return Object.entries(grupos);
});

// Determina si el rol concede todos los permisos de forma implícita.
function esAdministrador(rol: RolGestionado): boolean {
    return rol.tipo_rol === 'Administrador';
}

// Abre el formulario vacío para registrar un nuevo rol.
function abrirCreacion(): void {
    rolEnEdicion.value = null;
    formulario.reset();
    formulario.clearErrors();
    dialogoFormularioAbierto.value = true;
}

// Abre el formulario precargado con los datos del rol seleccionado.
function abrirEdicion(rol: RolGestionado): void {
    rolEnEdicion.value = rol;
    formulario.clearErrors();
    formulario.nombre = rol.nombre;
    formulario.tipo_rol = rol.tipo_rol;
    formulario.descripcion = rol.descripcion ?? '';
    // Las claves fuera del catálogo no tienen casilla y el servidor las rechazaría.
    formulario.permisos = (rol.permisos ?? []).filter((permiso) =>
        props.permisosDisponibles.includes(permiso),
    );
    dialogoFormularioAbierto.value = true;
}

// Marca o desmarca un permiso en el formulario.
function alternarPermiso(permiso: string, activo: boolean): void {
    formulario.permisos = activo
        ? [...formulario.permisos, permiso]
        : formulario.permisos.filter((actual) => actual !== permiso);
}

// Envía el formulario para crear o actualizar el rol según corresponda.
function guardar(): void {
    const destino = rolEnEdicion.value
        ? update(rolEnEdicion.value.id_rol)
        : store();

    formulario.submit(destino, {
        preserveScroll: true,
        onSuccess: () => {
            dialogoFormularioAbierto.value = false;
        },
    });
}

// Abre el diálogo de confirmación para eliminar el rol.
function solicitarEliminacion(rol: RolGestionado): void {
    rolParaEliminar.value = rol;
    dialogoEliminarAbierto.value = true;
}

// Elimina el rol seleccionado y cierra el diálogo al terminar.
function confirmarEliminacion(): void {
    if (!rolParaEliminar.value) {
        return;
    }

    eliminando.value = true;

    useForm({}).submit(destroy(rolParaEliminar.value.id_rol), {
        preserveScroll: true,
        onFinish: () => {
            eliminando.value = false;
            dialogoEliminarAbierto.value = false;
            rolParaEliminar.value = null;
        },
    });
}
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
        <Head title="Roles" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                title="Roles y permisos"
                description="Define los perfiles del sistema y los permisos que concede cada uno."
            />

            <div class="flex flex-wrap gap-2">
                <Button variant="outline" as-child data-test="ver-matriz">
                    <Link :href="matriz()">
                        <Grid3x3 class="size-4" />
                        <span>Matriz de permisos</span>
                    </Link>
                </Button>
                <Button
                    v-if="puedeGestionar"
                    data-test="nuevo-rol"
                    @click="abrirCreacion"
                >
                    <Plus class="size-4" />
                    <span>Nuevo rol</span>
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
                            >Listado de roles</CardTitle
                        >
                        <CardDescription>
                            Mostrando {{ rolesFiltrados.length }} de
                            {{ roles.length }} roles
                        </CardDescription>
                    </div>

                    <div class="relative w-full md:w-72">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            v-model="busqueda"
                            type="search"
                            placeholder="Buscar rol..."
                            class="pl-9"
                            data-test="buscar-roles-input"
                        />
                    </div>
                </div>
            </CardHeader>

            <CardContent class="p-0">
                <div
                    v-if="rolesFiltrados.length === 0"
                    class="flex flex-col items-center justify-center gap-3 px-6 py-14 text-center"
                >
                    <div
                        class="flex size-12 items-center justify-center rounded-full bg-muted"
                    >
                        <ShieldCheck class="size-6 text-muted-foreground" />
                    </div>
                    <p class="font-medium text-foreground">
                        {{
                            roles.length === 0
                                ? 'Aún no hay roles registrados'
                                : 'No se encontraron roles con ese término'
                        }}
                    </p>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-b bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="px-4 py-3">Rol</th>
                                <th class="px-4 py-3">Permisos</th>
                                <th class="px-4 py-3">Usuarios</th>
                                <th
                                    v-if="puedeGestionar"
                                    class="px-4 py-3 text-right"
                                >
                                    Acciones
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="rol in rolesFiltrados"
                                :key="rol.id_rol"
                                class="transition-colors hover:bg-muted/30"
                                :data-test="`fila-rol-${rol.id_rol}`"
                            >
                                <td class="px-4 py-3.5 align-top">
                                    <div class="font-medium text-foreground">
                                        {{ rol.nombre }}
                                    </div>
                                    <div
                                        class="mt-0.5 text-xs text-muted-foreground"
                                    >
                                        {{ rol.tipo_rol }}
                                    </div>
                                    <div
                                        v-if="rol.descripcion"
                                        class="mt-1 max-w-xs text-xs text-muted-foreground"
                                    >
                                        {{ rol.descripcion }}
                                    </div>
                                </td>

                                <td class="px-4 py-3.5 align-top">
                                    <Badge
                                        v-if="esAdministrador(rol)"
                                        variant="outline"
                                        class="border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300"
                                    >
                                        Acceso total
                                    </Badge>
                                    <div
                                        v-else-if="rol.permisos?.length"
                                        class="flex max-w-lg flex-wrap gap-1"
                                    >
                                        <Badge
                                            v-for="permiso in rol.permisos"
                                            :key="permiso"
                                            variant="secondary"
                                            class="font-mono text-[11px]"
                                        >
                                            {{ permiso }}
                                        </Badge>
                                    </div>
                                    <span
                                        v-else
                                        class="text-xs text-muted-foreground"
                                    >
                                        Sin permisos especiales
                                    </span>
                                </td>

                                <td class="px-4 py-3.5 align-top">
                                    {{ rol.usuarios_count }}
                                </td>

                                <td
                                    v-if="puedeGestionar"
                                    class="px-4 py-3.5 text-right align-top"
                                >
                                    <div
                                        class="flex items-center justify-end gap-2"
                                    >
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            :data-test="`editar-rol-${rol.id_rol}`"
                                            @click="abrirEdicion(rol)"
                                        >
                                            <Pencil class="size-3.5" />
                                            <span>Editar</span>
                                        </Button>
                                        <Button
                                            variant="destructive"
                                            size="sm"
                                            :disabled="rol.usuarios_count > 0"
                                            :title="
                                                rol.usuarios_count > 0
                                                    ? 'El rol tiene usuarios asignados'
                                                    : undefined
                                            "
                                            :data-test="`eliminar-rol-${rol.id_rol}`"
                                            @click="solicitarEliminacion(rol)"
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

        <!-- Diálogo para crear o editar un rol -->
        <Dialog v-model:open="dialogoFormularioAbierto">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <form class="space-y-6" @submit.prevent="guardar">
                    <DialogHeader class="space-y-2">
                        <DialogTitle>
                            {{ rolEnEdicion ? 'Editar rol' : 'Nuevo rol' }}
                        </DialogTitle>
                        <DialogDescription>
                            Los administradores tienen acceso total sin
                            necesidad de permisos individuales.
                        </DialogDescription>
                    </DialogHeader>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="rol-nombre">Nombre *</Label>
                            <Input
                                id="rol-nombre"
                                v-model="formulario.nombre"
                                required
                                maxlength="60"
                            />
                            <InputError :message="formulario.errors.nombre" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="rol-tipo">Tipo de rol *</Label>
                            <Input
                                id="rol-tipo"
                                v-model="formulario.tipo_rol"
                                required
                                maxlength="40"
                                placeholder="Ej. Boleteria"
                            />
                            <InputError :message="formulario.errors.tipo_rol" />
                        </div>

                        <div class="grid gap-2 sm:col-span-2">
                            <Label for="rol-descripcion">Descripción</Label>
                            <Input
                                id="rol-descripcion"
                                v-model="formulario.descripcion"
                            />
                            <InputError
                                :message="formulario.errors.descripcion"
                            />
                        </div>
                    </div>

                    <div class="space-y-3">
                        <Label>Permisos</Label>
                        <div
                            class="grid gap-4 rounded-lg border p-4 sm:grid-cols-2"
                        >
                            <div
                                v-for="[modulo, permisos] in permisosPorModulo"
                                :key="modulo"
                                class="space-y-2"
                            >
                                <p
                                    class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                                >
                                    {{ modulo }}
                                </p>
                                <label
                                    v-for="permiso in permisos"
                                    :key="permiso"
                                    class="flex items-center gap-2 text-sm"
                                >
                                    <Checkbox
                                        :model-value="
                                            formulario.permisos.includes(
                                                permiso,
                                            )
                                        "
                                        :data-test="`permiso-${permiso}`"
                                        @update:model-value="
                                            alternarPermiso(
                                                permiso,
                                                $event === true,
                                            )
                                        "
                                    />
                                    <span class="font-mono text-xs">{{
                                        permiso
                                    }}</span>
                                </label>
                            </div>
                        </div>
                        <InputError :message="formulario.errors.permisos" />
                    </div>

                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button type="button" variant="secondary">
                                Cancelar
                            </Button>
                        </DialogClose>
                        <Button
                            type="submit"
                            :disabled="formulario.processing"
                            data-test="guardar-rol"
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

        <!-- Diálogo de confirmación para eliminar un rol -->
        <Dialog v-model:open="dialogoEliminarAbierto">
            <DialogContent>
                <DialogHeader class="space-y-3">
                    <DialogTitle>¿Eliminar este rol?</DialogTitle>
                    <DialogDescription>
                        Se eliminará el rol
                        <strong class="text-foreground">{{
                            rolParaEliminar?.nombre
                        }}</strong
                        >. Esta acción no se puede deshacer.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary">
                            Cancelar
                        </Button>
                    </DialogClose>
                    <Button
                        variant="destructive"
                        :disabled="eliminando"
                        data-test="confirmar-eliminar-rol"
                        @click="confirmarEliminacion"
                    >
                        {{ eliminando ? 'Eliminando...' : 'Eliminar' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
