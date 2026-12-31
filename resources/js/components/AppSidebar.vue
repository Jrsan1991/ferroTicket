<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    BookOpen,
    CalendarCheck,
    MapPin,
    FolderGit2,
    LayoutGrid,
    Route,
    ShieldCheck,
    Ticket,
    TrainFront,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import { index as atractivosIndex } from '@/actions/App/Http/Controllers/AtractivoTuristicoController';
import { index as boletosIndex } from '@/actions/App/Http/Controllers/BoletoController';
import { index as reservasIndex } from '@/actions/App/Http/Controllers/ReservaController';
import { index as rolesIndex } from '@/actions/App/Http/Controllers/RolController';
import { index as rutasIndex } from '@/actions/App/Http/Controllers/RutaFerroviariaController';
import { index as viajesIndex } from '@/actions/App/Http/Controllers/ViajeController';
import { index as usuariosIndex } from '@/actions/App/Http/Controllers/UsuarioController';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';

const page = usePage();

// Determina si el rol del usuario autenticado concede el permiso indicado.
function tienePermiso(permiso: string): boolean {
    const rol = page.props.auth.user?.rol;

    if (!rol) {
        return false;
    }

    return (
        rol.tipo_rol === 'Administrador' ||
        (rol.permisos?.includes(permiso) ?? false)
    );
}

const puedeVerUsuarios = computed(() => tienePermiso('usuarios.ver'));
const puedeVerRoles = computed(() => tienePermiso('roles.ver'));

const mainNavItems = computed<NavItem[]>(() => [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Rutas',
        href: rutasIndex(),
        icon: Route,
    },
    {
        title: 'Viajes',
        href: viajesIndex(),
        icon: TrainFront,
    },
    {
        title: 'Atractivos',
        href: atractivosIndex(),
        icon: MapPin,
    },
    {
        title: 'Reservas',
        href: reservasIndex(),
        icon: CalendarCheck,
    },
    {
        title: 'Boletos',
        href: boletosIndex(),
        icon: Ticket,
    },
    ...(puedeVerUsuarios.value
        ? [
              {
                  title: 'Usuarios',
                  href: usuariosIndex(),
                  icon: Users,
              },
          ]
        : []),
    ...(puedeVerRoles.value
        ? [
              {
                  title: 'Roles',
                  href: rolesIndex(),
                  icon: ShieldCheck,
              },
          ]
        : []),
]);

const footerNavItems: NavItem[] = [
    {
        title: 'Repository',
        href: 'https://github.com/laravel/vue-starter-kit',
        icon: FolderGit2,
    },
    {
        title: 'Documentation',
        href: 'https://laravel.com/docs/starter-kits#vue',
        icon: BookOpen,
    },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
