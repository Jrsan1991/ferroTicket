<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { BookOpen, FolderGit2, LayoutGrid, Ticket, Users } from '@lucide/vue';
import { computed } from 'vue';
import { index as boletosIndex } from '@/actions/App/Http/Controllers/BoletoController';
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

// Muestra el enlace de Usuarios únicamente a quienes poseen autorización para consultarlos.
const puedeVerUsuarios = computed(() => {
    const rol = page.props.auth.user?.rol;

    if (!rol) {
        return false;
    }

    return (
        rol.tipo_rol === 'Administrador' ||
        (rol.permisos?.includes('usuarios.ver') ?? false)
    );
});

const mainNavItems = computed<NavItem[]>(() => [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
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
