<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import {
    CheckCircle2,
    Eye,
    Pencil,
    Plus,
    Search,
    ShieldCheck,
    Ticket,
    Trash2,
    Users,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    create,
    destroy,
    edit,
    index,
    show,
} from '@/actions/App/Http/Controllers/UsuarioController';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type {
    PermisosGestionUsuarios,
    RolResumen,
    UsuarioDetalle,
} from '@/types';

type Props = {
    usuarios: UsuarioDetalle[];
    roles: RolResumen[];
    permisos: PermisosGestionUsuarios;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Usuarios',
                href: index(),
            },
        ],
    },
});

const page = usePage();
const idUsuarioActual = computed(() => page.props.auth.user.id_usuario);

const busqueda = ref('');
const filtroRol = ref<string>('TODOS');
const usuarioParaEliminar = ref<UsuarioDetalle | null>(null);
const dialogoEliminarAbierto = ref(false);

// Filtra los usuarios por texto libre y por rol seleccionado.
const usuariosFiltrados = computed(() => {
    const termino = busqueda.value.trim().toLowerCase();

    return props.usuarios.filter((usuario) => {
        if (
            filtroRol.value !== 'TODOS' &&
            String(usuario.id_rol) !== filtroRol.value
        ) {
            return false;
        }

        if (!termino) {
            return true;
        }

        return [
            usuario.name,
            usuario.email,
            usuario.username,
            usuario.identificacion,
            usuario.ciudad ?? '',
            usuario.rol?.nombre ?? '',
        ].some((campo) => campo.toLowerCase().includes(termino));
    });
});

// Calcula métricas generales del padrón de usuarios.
const resumen = computed(() => ({
    total: props.usuarios.length,
    administradores: props.usuarios.filter(
        (u) => u.rol?.tipo_rol === 'Administrador',
    ).length,
    verificados: props.usuarios.filter((u) => u.email_verified_at !== null)
        .length,
    conReservas: props.usuarios.filter((u) => (u.reservas_count ?? 0) > 0)
        .length,
}));

// Verifica si el usuario autenticado puede editar al usuario objetivo según jerarquía.
function puedeEditarUsuario(objetivo: UsuarioDetalle): boolean {
    if (!props.permisos.editar) {
        return false;
    }

    return (
        props.permisos.esAdministrador ||
        objetivo.rol?.tipo_rol !== 'Administrador'
    );
}

// Verifica si el usuario autenticado puede eliminar al usuario objetivo.
function puedeEliminarUsuario(objetivo: UsuarioDetalle): boolean {
    if (
        !props.permisos.eliminar ||
        objetivo.id_usuario === idUsuarioActual.value
    ) {
        return false;
    }

    return (
        props.permisos.esAdministrador ||
        objetivo.rol?.tipo_rol !== 'Administrador'
    );
}

// Abre el diálogo de confirmación para eliminar un usuario.
function solicitarEliminacion(usuario: UsuarioDetalle): void {
    usuarioParaEliminar.value = usuario;
    dialogoEliminarAbierto.value = true;
}

// Cierra el diálogo de confirmación de eliminación.
function cerrarDialogoEliminacion(): void {
    dialogoEliminarAbierto.value = false;
    usuarioParaEliminar.value = null;
}

// Obtiene las iniciales del usuario para su avatar.
function obtenerIniciales(usuario: UsuarioDetalle): string {
    const inicialNombre = usuario.nombre.trim().charAt(0);
    const inicialApellido = usuario.apellido.trim().charAt(0);

    return `${inicialNombre}${inicialApellido}`.toUpperCase() || 'U';
}

// Devuelve las clases de color para la etiqueta del rol.
function clasesRol(tipoRol: string | undefined): string {
    switch (tipoRol) {
        case 'Administrador':
            return 'border-purple-200 bg-purple-50 text-purple-700 dark:border-purple-500/30 dark:bg-purple-500/10 dark:text-purple-300';
        case 'Operador':
            return 'border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-500/30 dark:bg-sky-500/10 dark:text-sky-300';
        case 'Boleteria':
            return 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300';
        case 'Control':
        case 'Seguridad':
            return 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300';
        default:
            return 'border-border bg-muted/50 text-muted-foreground';
    }
}

// Restablece los criterios de búsqueda y filtro de rol.
function limpiarFiltros(): void {
    busqueda.value = '';
    filtroRol.value = 'TODOS';
}
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
        <Head title="Usuarios" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                title="Gestión de usuarios"
                description="Administra las cuentas de personal operativo, administradores y turistas registrados."
            />

            <Button v-if="permisos.crear" as-child>
                <Link :href="create()" data-test="crear-usuario-link">
                    <Plus class="size-4" />
                    <span>Nuevo usuario</span>
                </Link>
            </Button>
        </div>

        <!-- Tarjetas de resumen estadístico -->
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Card class="py-4">
                <CardHeader
                    class="flex flex-row items-center justify-between pb-2"
                >
                    <CardDescription>Total de usuarios</CardDescription>
                    <Users class="size-4 text-muted-foreground" />
                </CardHeader>
                <CardContent>
                    <div class="text-2xl font-semibold">
                        {{ resumen.total }}
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Cuentas registradas en el sistema
                    </p>
                </CardContent>
            </Card>

            <Card class="py-4">
                <CardHeader
                    class="flex flex-row items-center justify-between pb-2"
                >
                    <CardDescription>Administradores</CardDescription>
                    <ShieldCheck
                        class="size-4 text-purple-600 dark:text-purple-400"
                    />
                </CardHeader>
                <CardContent>
                    <div class="text-2xl font-semibold">
                        {{ resumen.administradores }}
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Con acceso total a módulos
                    </p>
                </CardContent>
            </Card>

            <Card class="py-4">
                <CardHeader
                    class="flex flex-row items-center justify-between pb-2"
                >
                    <CardDescription>Correos verificados</CardDescription>
                    <CheckCircle2
                        class="size-4 text-emerald-600 dark:text-emerald-400"
                    />
                </CardHeader>
                <CardContent>
                    <div class="text-2xl font-semibold">
                        {{ resumen.verificados }}
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Cuentas con correo confirmado
                    </p>
                </CardContent>
            </Card>

            <Card class="py-4">
                <CardHeader
                    class="flex flex-row items-center justify-between pb-2"
                >
                    <CardDescription>Con reservas</CardDescription>
                    <Ticket class="size-4 text-muted-foreground" />
                </CardHeader>
                <CardContent>
                    <div class="text-2xl font-semibold">
                        {{ resumen.conReservas }}
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Usuarios con historial de viajes
                    </p>
                </CardContent>
            </Card>
        </div>

        <!-- Filtros y tabla de usuarios -->
        <Card>
            <CardHeader class="border-b pb-4">
                <div
                    class="flex flex-col justify-between gap-4 md:flex-row md:items-center"
                >
                    <div>
                        <CardTitle class="text-base"
                            >Directorio de usuarios</CardTitle
                        >
                        <CardDescription>
                            Mostrando {{ usuariosFiltrados.length }} de
                            {{ usuarios.length }} usuarios
                        </CardDescription>
                    </div>

                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                        <div class="relative w-full sm:w-72">
                            <Search
                                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <Input
                                v-model="busqueda"
                                type="search"
                                placeholder="Buscar nombre, correo o cédula..."
                                class="pl-9"
                                data-test="buscar-usuarios-input"
                            />
                        </div>

                        <Select v-model="filtroRol">
                            <SelectTrigger
                                class="w-full sm:w-48"
                                aria-label="Filtrar por rol"
                            >
                                <SelectValue placeholder="Rol" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="TODOS"
                                    >Todos los roles</SelectItem
                                >
                                <SelectItem
                                    v-for="rol in roles"
                                    :key="rol.id_rol"
                                    :value="String(rol.id_rol)"
                                >
                                    {{ rol.nombre }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>
            </CardHeader>

            <CardContent class="p-0">
                <!-- Estado vacío -->
                <div
                    v-if="usuariosFiltrados.length === 0"
                    class="flex flex-col items-center justify-center gap-3 px-6 py-14 text-center"
                >
                    <div
                        class="flex size-12 items-center justify-center rounded-full bg-muted"
                    >
                        <Users class="size-6 text-muted-foreground" />
                    </div>
                    <div class="space-y-1">
                        <p class="font-medium text-foreground">
                            No se encontraron usuarios
                        </p>
                        <p class="max-w-md text-sm text-muted-foreground">
                            Ajusta el término de búsqueda o selecciona otro rol
                            para ver resultados.
                        </p>
                    </div>
                    <Button
                        v-if="usuarios.length > 0"
                        variant="outline"
                        size="sm"
                        @click="limpiarFiltros"
                    >
                        Limpiar filtros
                    </Button>
                </div>

                <!-- Tabla responsiva -->
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-b bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="px-4 py-3">Usuario</th>
                                <th class="px-4 py-3">Identificación</th>
                                <th class="px-4 py-3">Rol</th>
                                <th class="px-4 py-3">Estado correo</th>
                                <th class="px-4 py-3">Reservas</th>
                                <th class="px-4 py-3 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="usuario in usuariosFiltrados"
                                :key="usuario.id_usuario"
                                class="transition-colors hover:bg-muted/30"
                                :data-test="`fila-usuario-${usuario.id_usuario}`"
                            >
                                <td class="px-4 py-3.5 align-middle">
                                    <div class="flex items-center gap-3">
                                        <div
                                            class="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-semibold text-primary"
                                        >
                                            {{ obtenerIniciales(usuario) }}
                                        </div>
                                        <div class="min-w-0">
                                            <div
                                                class="flex items-center gap-1.5 font-medium text-foreground"
                                            >
                                                <span class="truncate">{{
                                                    usuario.name
                                                }}</span>
                                                <Badge
                                                    v-if="
                                                        usuario.id_usuario ===
                                                        idUsuarioActual
                                                    "
                                                    variant="secondary"
                                                    class="px-1.5 py-0 text-[10px]"
                                                >
                                                    Tú
                                                </Badge>
                                            </div>
                                            <div
                                                class="truncate text-xs text-muted-foreground"
                                            >
                                                {{ usuario.email }} · @{{
                                                    usuario.username
                                                }}
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <td class="px-4 py-3.5 align-middle">
                                    <div class="font-mono text-xs font-medium">
                                        {{ usuario.identificacion }}
                                    </div>
                                    <div
                                        v-if="
                                            usuario.ciudad || usuario.telefono
                                        "
                                        class="mt-0.5 text-xs text-muted-foreground"
                                    >
                                        {{
                                            [usuario.ciudad, usuario.telefono]
                                                .filter(Boolean)
                                                .join(' · ')
                                        }}
                                    </div>
                                </td>

                                <td class="px-4 py-3.5 align-middle">
                                    <Badge
                                        variant="outline"
                                        :class="
                                            clasesRol(usuario.rol?.tipo_rol)
                                        "
                                    >
                                        {{ usuario.rol?.nombre ?? 'Sin rol' }}
                                    </Badge>
                                </td>

                                <td class="px-4 py-3.5 align-middle">
                                    <Badge
                                        v-if="usuario.email_verified_at"
                                        variant="outline"
                                        class="border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300"
                                    >
                                        Verificado
                                    </Badge>
                                    <Badge
                                        v-else
                                        variant="outline"
                                        class="border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300"
                                    >
                                        Pendiente
                                    </Badge>
                                </td>

                                <td
                                    class="px-4 py-3.5 align-middle text-xs text-muted-foreground"
                                >
                                    {{ usuario.reservas_count ?? 0 }}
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
                                                :href="show(usuario.id_usuario)"
                                                prefetch
                                                :data-test="`ver-usuario-${usuario.id_usuario}`"
                                            >
                                                <Eye class="size-3.5" />
                                                <span>Ver</span>
                                            </Link>
                                        </Button>

                                        <Button
                                            v-if="puedeEditarUsuario(usuario)"
                                            variant="outline"
                                            size="sm"
                                            as-child
                                        >
                                            <Link
                                                :href="edit(usuario.id_usuario)"
                                                prefetch
                                                :data-test="`editar-usuario-${usuario.id_usuario}`"
                                            >
                                                <Pencil class="size-3.5" />
                                                <span>Editar</span>
                                            </Link>
                                        </Button>

                                        <Button
                                            v-if="puedeEliminarUsuario(usuario)"
                                            variant="destructive"
                                            size="sm"
                                            :disabled="
                                                (usuario.reservas_count ?? 0) >
                                                0
                                            "
                                            :title="
                                                (usuario.reservas_count ?? 0) >
                                                0
                                                    ? 'No se puede eliminar un usuario con reservas asociadas'
                                                    : 'Eliminar usuario'
                                            "
                                            :data-test="`eliminar-usuario-${usuario.id_usuario}`"
                                            @click="
                                                solicitarEliminacion(usuario)
                                            "
                                        >
                                            <Trash2 class="size-3.5" />
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </CardContent>
        </Card>

        <!-- Diálogo de confirmación para eliminar un usuario -->
        <Dialog v-model:open="dialogoEliminarAbierto">
            <DialogContent>
                <Form
                    v-if="usuarioParaEliminar"
                    v-bind="destroy.form(usuarioParaEliminar.id_usuario)"
                    :options="{ preserveScroll: true }"
                    class="space-y-6"
                    @success="cerrarDialogoEliminacion"
                    v-slot="{ processing }"
                >
                    <DialogHeader class="space-y-3">
                        <DialogTitle>¿Eliminar este usuario?</DialogTitle>
                        <DialogDescription>
                            Estás a punto de eliminar permanentemente la cuenta
                            de
                            <strong class="text-foreground">
                                {{ usuarioParaEliminar.name }}
                            </strong>
                            (<span class="font-mono">{{
                                usuarioParaEliminar.email
                            }}</span
                            >). Esta acción no se puede deshacer.
                        </DialogDescription>
                    </DialogHeader>

                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button
                                type="button"
                                variant="secondary"
                                @click="cerrarDialogoEliminacion"
                            >
                                Cancelar
                            </Button>
                        </DialogClose>

                        <Button
                            type="submit"
                            variant="destructive"
                            :disabled="processing"
                            data-test="confirmar-eliminar-usuario"
                        >
                            {{
                                processing
                                    ? 'Eliminando...'
                                    : 'Confirmar eliminación'
                            }}
                        </Button>
                    </DialogFooter>
                </Form>
            </DialogContent>
        </Dialog>
    </div>
</template>

