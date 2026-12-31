<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    CheckCircle2,
    Eye,
    Pencil,
    Plus,
    Search,
    ShieldCheck,
    Ticket,
    Users,
    UserX,
} from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import { computed, ref } from 'vue';
import {
    create,
    edit,
    index,
    show,
} from '@/actions/App/Http/Controllers/UsuarioController';
import DesactivarUsuarioDialog from '@/components/DesactivarUsuarioDialog.vue';
import EstadoCuentaBadge from '@/components/EstadoCuentaBadge.vue';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type {
    FiltrosUsuarios,
    Paginado,
    PermisosGestionUsuarios,
    ResumenUsuarios,
    RolResumen,
    UsuarioDetalle,
} from '@/types';

type Props = {
    usuarios: Paginado<UsuarioDetalle>;
    filtros: FiltrosUsuarios;
    resumen: ResumenUsuarios;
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

const TODOS = 'TODOS';

const busqueda = ref<string>(props.filtros.buscar ?? '');
const filtroRol = ref<string>(
    props.filtros.id_rol ? String(props.filtros.id_rol) : TODOS,
);
const filtroEstado = ref<string>(props.filtros.estado ?? TODOS);
const usuarioParaDesactivar = ref<UsuarioDetalle | null>(null);
const dialogoDesactivarAbierto = ref(false);

const hayFiltros = computed(
    () =>
        busqueda.value.trim() !== '' ||
        filtroRol.value !== TODOS ||
        filtroEstado.value !== TODOS,
);

// Pide al servidor la primera página con los filtros actuales.
function filtrar(): void {
    router.get(
        index.url(),
        {
            buscar: busqueda.value.trim() || undefined,
            id_rol: filtroRol.value === TODOS ? undefined : filtroRol.value,
            estado:
                filtroEstado.value === TODOS ? undefined : filtroEstado.value,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['usuarios', 'filtros'],
        },
    );
}

// Espera a que se termine de escribir antes de consultar.
const filtrarAlEscribir = useDebounceFn(filtrar, 300);

function limpiarFiltros(): void {
    busqueda.value = '';
    filtroRol.value = TODOS;
    filtroEstado.value = TODOS;
    filtrar();
}

// Refleja la jerarquía del servidor: sin ser administrador solo se gestionan cuentas
// propias o cuyos permisos también se tienen.
function puedeGestionar(objetivo: UsuarioDetalle): boolean {
    if (
        props.permisos.esAdministrador ||
        objetivo.id_usuario === idUsuarioActual.value
    ) {
        return true;
    }

    const propios = page.props.auth.user.rol?.permisos ?? [];

    return (
        objetivo.rol?.tipo_rol !== 'Administrador' &&
        (objetivo.rol?.permisos ?? []).every((permiso) =>
            propios.includes(permiso),
        )
    );
}

function puedeEditarUsuario(objetivo: UsuarioDetalle): boolean {
    return props.permisos.editar && puedeGestionar(objetivo);
}

// Solo se desactivan cuentas activas y ajenas, respetando la jerarquía.
function puedeDesactivarUsuario(objetivo: UsuarioDetalle): boolean {
    if (
        !props.permisos.eliminar ||
        !objetivo.activo ||
        objetivo.id_usuario === idUsuarioActual.value
    ) {
        return false;
    }

    return puedeGestionar(objetivo);
}

function solicitarDesactivacion(usuario: UsuarioDetalle): void {
    usuarioParaDesactivar.value = usuario;
    dialogoDesactivarAbierto.value = true;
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

// Traduce las etiquetas HTML del paginador de Laravel a texto plano.
function etiquetaEnlace(etiqueta: string): string {
    return etiqueta
        .replace('&laquo; Previous', '« Anterior')
        .replace('Next &raquo;', 'Siguiente »');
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
                        Activos: {{ resumen.activos }} · Inactivos:
                        {{ resumen.total - resumen.activos }}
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
                <div class="flex flex-col gap-4">
                    <div>
                        <CardTitle class="text-base"
                            >Directorio de usuarios</CardTitle
                        >
                        <CardDescription>
                            <template v-if="usuarios.from !== null">
                                Mostrando {{ usuarios.from }}–{{
                                    usuarios.to
                                }}
                                de {{ usuarios.total }}
                                {{
                                    usuarios.total === 1
                                        ? 'usuario'
                                        : 'usuarios'
                                }}
                            </template>
                            <template v-else>Sin resultados</template>
                        </CardDescription>
                    </div>

                    <div
                        class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center"
                    >
                        <div class="relative w-full sm:min-w-64 sm:flex-1">
                            <Search
                                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <Input
                                v-model="busqueda"
                                type="search"
                                maxlength="100"
                                placeholder="Buscar nombre, correo o cédula..."
                                class="pl-9"
                                aria-label="Buscar usuarios"
                                data-test="buscar-usuarios-input"
                                @update:model-value="filtrarAlEscribir"
                            />
                        </div>

                        <Select
                            v-model="filtroRol"
                            @update:model-value="filtrar"
                        >
                            <SelectTrigger
                                class="w-full sm:w-48"
                                aria-label="Filtrar por rol"
                                data-test="filtro-rol"
                            >
                                <SelectValue placeholder="Rol" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem :value="TODOS"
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

                        <Select
                            v-model="filtroEstado"
                            @update:model-value="filtrar"
                        >
                            <SelectTrigger
                                class="w-full sm:w-44"
                                aria-label="Filtrar por estado"
                                data-test="filtro-estado"
                            >
                                <SelectValue placeholder="Estado" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem :value="TODOS"
                                    >Todos los estados</SelectItem
                                >
                                <SelectItem value="activo">Activos</SelectItem>
                                <SelectItem value="inactivo"
                                    >Inactivos</SelectItem
                                >
                            </SelectContent>
                        </Select>
                    </div>
                </div>
            </CardHeader>

            <CardContent class="p-0">
                <!-- Estado vacío -->
                <div
                    v-if="usuarios.data.length === 0"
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
                            Ajusta el término de búsqueda o los filtros para ver
                            resultados.
                        </p>
                    </div>
                    <Button
                        v-if="hayFiltros"
                        variant="outline"
                        size="sm"
                        @click="limpiarFiltros"
                    >
                        Limpiar filtros
                    </Button>
                    <Button
                        v-else-if="usuarios.current_page > 1"
                        variant="outline"
                        size="sm"
                        @click="filtrar"
                    >
                        Ir a la primera página
                    </Button>
                </div>

                <!-- Tabla responsiva: en pantallas pequeñas se ocultan las columnas secundarias -->
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-b bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="px-3 py-3 sm:px-4">Usuario</th>
                                <th class="hidden px-4 py-3 xl:table-cell">
                                    Identificación
                                </th>
                                <th class="hidden px-4 py-3 lg:table-cell">
                                    Rol
                                </th>
                                <th class="hidden px-4 py-3 sm:table-cell">
                                    Estado
                                </th>
                                <th class="hidden px-4 py-3 2xl:table-cell">
                                    Correo
                                </th>
                                <th class="hidden px-4 py-3 2xl:table-cell">
                                    Reservas
                                </th>
                                <th class="px-3 py-3 text-right sm:px-4">
                                    Acciones
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="usuario in usuarios.data"
                                :key="usuario.id_usuario"
                                class="transition-colors hover:bg-muted/30"
                                :data-test="`fila-usuario-${usuario.id_usuario}`"
                            >
                                <td class="px-3 py-3.5 align-middle sm:px-4">
                                    <div class="flex items-center gap-3">
                                        <div
                                            class="hidden size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-semibold text-primary lg:flex"
                                        >
                                            {{ obtenerIniciales(usuario) }}
                                        </div>
                                        <div class="min-w-0">
                                            <div
                                                class="flex items-center gap-1.5 font-medium text-foreground"
                                            >
                                                <span>{{ usuario.name }}</span>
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
                                                class="max-w-40 truncate text-xs text-muted-foreground lg:max-w-56 xl:max-w-xs"
                                            >
                                                {{ usuario.email }} · @{{
                                                    usuario.username
                                                }}
                                            </div>
                                            <div
                                                class="mt-1 flex items-center gap-2 text-xs text-muted-foreground lg:hidden"
                                            >
                                                <span>{{
                                                    usuario.rol?.nombre
                                                }}</span>
                                                <EstadoCuentaBadge
                                                    :activo="usuario.activo"
                                                    class="sm:hidden"
                                                />
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <td
                                    class="hidden px-4 py-3.5 align-middle xl:table-cell"
                                >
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

                                <td
                                    class="hidden px-4 py-3.5 align-middle lg:table-cell"
                                >
                                    <Badge
                                        variant="outline"
                                        :class="
                                            clasesRol(usuario.rol?.tipo_rol)
                                        "
                                    >
                                        {{ usuario.rol?.nombre ?? 'Sin rol' }}
                                    </Badge>
                                </td>

                                <td
                                    class="hidden px-4 py-3.5 align-middle sm:table-cell"
                                >
                                    <EstadoCuentaBadge
                                        :activo="usuario.activo"
                                    />
                                </td>

                                <td
                                    class="hidden px-4 py-3.5 align-middle 2xl:table-cell"
                                >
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
                                    class="hidden px-4 py-3.5 align-middle text-xs text-muted-foreground 2xl:table-cell"
                                >
                                    {{ usuario.reservas_count ?? 0 }}
                                </td>

                                <td
                                    class="px-3 py-3.5 text-right align-middle sm:px-4"
                                >
                                    <div
                                        class="flex items-center justify-end gap-1 sm:gap-2"
                                    >
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            as-child
                                        >
                                            <Link
                                                :href="show(usuario.id_usuario)"
                                                prefetch
                                                title="Ver ficha"
                                                :data-test="`ver-usuario-${usuario.id_usuario}`"
                                            >
                                                <Eye class="size-3.5" />
                                                <span
                                                    class="sr-only xl:not-sr-only"
                                                    >Ver</span
                                                >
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
                                                title="Editar usuario"
                                                :data-test="`editar-usuario-${usuario.id_usuario}`"
                                            >
                                                <Pencil class="size-3.5" />
                                                <span
                                                    class="sr-only xl:not-sr-only"
                                                    >Editar</span
                                                >
                                            </Link>
                                        </Button>

                                        <Button
                                            v-if="
                                                puedeDesactivarUsuario(usuario)
                                            "
                                            variant="destructive"
                                            size="sm"
                                            title="Desactivar cuenta"
                                            aria-label="Desactivar cuenta"
                                            :data-test="`eliminar-usuario-${usuario.id_usuario}`"
                                            @click="
                                                solicitarDesactivacion(usuario)
                                            "
                                        >
                                            <UserX class="size-3.5" />
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <nav
                    v-if="usuarios.last_page > 1"
                    class="flex flex-wrap items-center justify-center gap-1 border-t p-4"
                    aria-label="Paginación"
                >
                    <template
                        v-for="(enlace, posicion) in usuarios.links"
                        :key="posicion"
                    >
                        <Button
                            v-if="enlace.url"
                            :variant="enlace.active ? 'default' : 'outline'"
                            size="sm"
                            as-child
                        >
                            <Link
                                :href="enlace.url"
                                preserve-scroll
                                preserve-state
                                :only="['usuarios', 'filtros']"
                            >
                                {{ etiquetaEnlace(enlace.label) }}
                            </Link>
                        </Button>
                        <Button v-else variant="ghost" size="sm" disabled>
                            {{ etiquetaEnlace(enlace.label) }}
                        </Button>
                    </template>
                </nav>
            </CardContent>
        </Card>

        <DesactivarUsuarioDialog
            v-model:open="dialogoDesactivarAbierto"
            :usuario="usuarioParaDesactivar"
        />
    </div>
</template>
