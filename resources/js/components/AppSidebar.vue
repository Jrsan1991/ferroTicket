<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    BookOpen,
    Bell,
    ClipboardList,
    ScanLine,
    CalendarCheck,
    CreditCard,
    ShieldAlert,
    Siren,
    UserRound,
    MapPin,
    FolderGit2,
    LayoutGrid,
    Route,
    Tag,
    ShieldCheck,
    Ticket,
    TrainFront,
    Users,
    Store,
    Receipt,
    Scale,
    ChartColumn,
    QrCode,
    MailCheck,
} from '@lucide/vue';
import { computed } from 'vue';
import { escaner } from '@/actions/App/Http/Controllers/AbordajeController';
import { index as atractivosIndex } from '@/actions/App/Http/Controllers/AtractivoTuristicoController';
import { index as enviosIndex } from '@/actions/App/Http/Controllers/AvisoController';
import { index as bitacoraIndex } from '@/actions/App/Http/Controllers/BitacoraAuditoriaController';
import { index as boletosIndex } from '@/actions/App/Http/Controllers/BoletoController';
import { index as incidenciasIndex } from '@/actions/App/Http/Controllers/IncidenciaOperativaController';
import { index as notificacionesIndex } from '@/actions/App/Http/Controllers/NotificacionController';
import { index as pagosIndex } from '@/actions/App/Http/Controllers/PagoController';
import { index as pasajerosIndex } from '@/actions/App/Http/Controllers/PasajeroController';
import { index as reservasIndex } from '@/actions/App/Http/Controllers/ReservaController';
import { index as rolesIndex } from '@/actions/App/Http/Controllers/RolController';
import { index as rutasIndex } from '@/actions/App/Http/Controllers/RutaFerroviariaController';
import { index as tarifasIndex } from '@/actions/App/Http/Controllers/TarifaController';
import { index as validacionesIndex } from '@/actions/App/Http/Controllers/ValidacionAbordajeController';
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
import { dashboard, taquilla } from '@/routes';
import { index as alertasIndex } from '@/routes/alertas';
import { index as conciliacionIndex } from '@/routes/conciliacion';
import { index as reportesIndex } from '@/routes/reportes';
import { index as ventasIndex } from '@/routes/ventas';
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
const puedeVerBitacora = computed(() => tienePermiso('bitacora.ver'));
const puedeVerAlertas = computed(() => tienePermiso('alertas.ver'));
const puedeVerValidaciones = computed(() => tienePermiso('validaciones.ver'));
const puedeVerIncidencias = computed(() => tienePermiso('incidencias.ver'));
const puedeVender = computed(() => tienePermiso('ventas.registrar'));
const puedeConciliar = computed(() => tienePermiso('pagos.ver'));
const puedeVerReportes = computed(() => tienePermiso('reportes.ver'));
const puedeValidar = computed(() => tienePermiso('validaciones.registrar'));
const puedeVerEnvios = computed(() => tienePermiso('notificaciones.enviar'));
const puedeVerVentas = computed(
    () => puedeVender.value || tienePermiso('pagos.ver'),
);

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
        title: 'Tarifas',
        href: tarifasIndex(),
        icon: Tag,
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
        title: 'Pagos',
        href: pagosIndex(),
        icon: CreditCard,
    },
    ...(puedeVender.value
        ? [{ title: 'Taquilla', href: taquilla(), icon: Store }]
        : []),
    ...(puedeVerVentas.value
        ? [{ title: 'Ventas', href: ventasIndex(), icon: Receipt }]
        : []),
    ...(puedeConciliar.value
        ? [{ title: 'Conciliación', href: conciliacionIndex(), icon: Scale }]
        : []),
    ...(puedeVerReportes.value
        ? [{ title: 'Reportes', href: reportesIndex(), icon: ChartColumn }]
        : []),
    {
        title: 'Boletos',
        href: boletosIndex(),
        icon: Ticket,
    },
    {
        title: 'Notificaciones',
        href: notificacionesIndex(),
        icon: Bell,
    },
    {
        title: 'Pasajeros',
        href: pasajerosIndex(),
        icon: UserRound,
    },
    ...(puedeValidar.value
        ? [{ title: 'Escáner de andén', href: escaner(), icon: QrCode }]
        : []),
    ...(puedeVerValidaciones.value
        ? [
              {
                  title: 'Validaciones',
                  href: validacionesIndex(),
                  icon: ScanLine,
              },
          ]
        : []),
    ...(puedeVerEnvios.value
        ? [{ title: 'Envíos de correo', href: enviosIndex(), icon: MailCheck }]
        : []),
    ...(puedeVerBitacora.value
        ? [
              {
                  title: 'Bitácora',
                  href: bitacoraIndex(),
                  icon: ClipboardList,
              },
          ]
        : []),
    ...(puedeVerAlertas.value
        ? [
              {
                  title: 'Alertas de seguridad',
                  href: alertasIndex(),
                  icon: Siren,
                  badge: page.props.alertasNuevas ?? 0,
              },
          ]
        : []),
    ...(puedeVerIncidencias.value
        ? [
              {
                  title: 'Incidencias',
                  href: incidenciasIndex(),
                  icon: ShieldAlert,
              },
          ]
        : []),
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
