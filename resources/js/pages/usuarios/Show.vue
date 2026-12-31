<script setup lang="ts">
import { Form, Head, Link, setLayoutProps, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Calendar,
    CheckCircle2,
    KeyRound,
    Mail,
    MapPin,
    Pencil,
    Phone,
    ShieldCheck,
    User,
    UserX,
} from '@lucide/vue';
import { computed, ref, watchEffect } from 'vue';
import {
    edit,
    index,
    show,
    update,
} from '@/actions/App/Http/Controllers/UsuarioController';
import DesactivarUsuarioDialog from '@/components/DesactivarUsuarioDialog.vue';
import EstadoCuentaBadge from '@/components/EstadoCuentaBadge.vue';
import InputError from '@/components/InputError.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { BreadcrumbItem, RolResumen, UsuarioDetalle } from '@/types';

type Props = {
    usuario: UsuarioDetalle;
    roles: RolResumen[];
    puedeListar: boolean;
    puedeEditar: boolean;
    puedeCambiarRol: boolean;
    puedeEliminar: boolean;
};

const props = defineProps<Props>();

const page = usePage();
const dialogoDesactivarAbierto = ref(false);
const dialogoRolAbierto = ref(false);
const idRolSeleccionado = ref<string>(String(props.usuario.id_rol));

const cambiaRol = computed(
    () => idRolSeleccionado.value !== String(props.usuario.id_rol),
);
// Nombres fijados al abrir la confirmación, para que no cambien mientras se cierra.
const cambioDeRol = ref({ anterior: '', nuevo: '' });

function pedirConfirmacionDeRol(): void {
    cambioDeRol.value = {
        anterior: props.usuario.rol?.nombre ?? 'Sin rol',
        nuevo:
            props.roles.find(
                (rol) => String(rol.id_rol) === idRolSeleccionado.value,
            )?.nombre ?? '',
    };
    dialogoRolAbierto.value = true;
}

// Configura dinámicamente las migas de pan según si el usuario tiene permiso para ver el listado general.
watchEffect(() => {
    const migas: BreadcrumbItem[] = [];

    if (props.puedeListar) {
        migas.push({
            title: 'Usuarios',
            href: index(),
        });
    }

    migas.push({
        title: props.usuario.name,
        href: show(props.usuario.id_usuario),
    });

    setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
        breadcrumbs: migas,
    });
});

const esUsuarioActual = computed(
    () => page.props.auth.user.id_usuario === props.usuario.id_usuario,
);

const permisosRol = computed(() => props.usuario.rol?.permisos ?? []);

// Obtiene las iniciales del nombre y apellido del usuario.
const iniciales = computed(() => {
    const n = props.usuario.nombre.trim().charAt(0);
    const a = props.usuario.apellido.trim().charAt(0);

    return `${n}${a}`.toUpperCase() || 'U';
});

// Formatea una fecha ISO (con hora) en español.
function formatearFechaHora(
    fecha: string | null | undefined,
    textoAlternativo = 'No registrada',
): string {
    if (!fecha) {
        return textoAlternativo;
    }

    return new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(fecha));
}

// Formatea únicamente la fecha en español.
function formatearSoloFecha(
    fecha: string | null | undefined,
    textoAlternativo = 'No registrada',
): string {
    if (!fecha) {
        return textoAlternativo;
    }

    return new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'long',
    }).format(new Date(fecha));
}
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
        <Head :title="`Usuario ${usuario.name}`" />

        <!-- Barra superior de navegación y acciones -->
        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <div>
                <Button v-if="puedeListar" variant="outline" size="sm" as-child>
                    <Link :href="index()">
                        <ArrowLeft class="size-4" />
                        <span>Volver a usuarios</span>
                    </Link>
                </Button>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Button v-if="puedeEditar" variant="outline" size="sm" as-child>
                    <Link
                        :href="edit(usuario.id_usuario)"
                        data-test="editar-usuario-button"
                    >
                        <Pencil class="size-4" />
                        <span>Editar usuario</span>
                    </Link>
                </Button>

                <Button
                    v-if="puedeEliminar"
                    variant="destructive"
                    size="sm"
                    data-test="abrir-eliminar-usuario"
                    @click="dialogoDesactivarAbierto = true"
                >
                    <UserX class="size-4" />
                    <span>Desactivar cuenta</span>
                </Button>
            </div>
        </div>

        <Alert v-if="!usuario.activo" variant="destructive">
            <UserX />
            <AlertTitle>Cuenta desactivada</AlertTitle>
            <AlertDescription>
                <p>
                    Motivo:
                    {{ usuario.motivo_baja || 'No registrado' }} · Fecha de
                    baja: {{ formatearFechaHora(usuario.fecha_baja) }}
                </p>
                <p>No puede iniciar sesión; su historial se conserva.</p>
            </AlertDescription>
        </Alert>

        <!-- Cabecera de perfil del usuario -->
        <Card>
            <CardContent
                class="flex flex-col justify-between gap-6 pt-6 sm:flex-row sm:items-center"
            >
                <div class="flex items-center gap-4">
                    <div
                        class="flex size-16 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xl font-bold text-primary"
                    >
                        {{ iniciales }}
                    </div>
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h1 class="text-xl font-bold text-foreground">
                                {{ usuario.name }}
                            </h1>
                            <Badge v-if="esUsuarioActual" variant="secondary">
                                Tu cuenta
                            </Badge>
                        </div>
                        <p class="text-sm text-muted-foreground">
                            @{{ usuario.username }} · ID
                            <span class="font-mono">{{
                                usuario.identificacion
                            }}</span>
                        </p>
                        <p class="text-xs text-muted-foreground">
                            Registrado el
                            {{ formatearFechaHora(usuario.created_at) }}
                        </p>
                        <p
                            v-if="usuario.editor"
                            class="text-xs text-muted-foreground"
                        >
                            Última modificación el
                            {{ formatearFechaHora(usuario.updated_at) }} por
                            {{ usuario.editor.name }}
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <EstadoCuentaBadge
                        :activo="usuario.activo"
                        class="px-3 py-1"
                    />

                    <Badge variant="default" class="px-3 py-1">
                        {{ usuario.rol?.nombre ?? 'Sin rol' }}
                    </Badge>

                    <Badge
                        v-if="usuario.email_verified_at"
                        variant="outline"
                        class="gap-1 border-emerald-200 bg-emerald-50 px-3 py-1 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300"
                    >
                        <CheckCircle2 class="size-3.5" />
                        <span>Correo verificado</span>
                    </Badge>
                    <Badge
                        v-else
                        variant="outline"
                        class="border-amber-200 bg-amber-50 px-3 py-1 text-amber-700 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300"
                    >
                        Verificación pendiente
                    </Badge>

                    <Badge
                        v-if="usuario.two_factor_confirmed_at"
                        variant="secondary"
                        class="gap-1 px-3 py-1"
                    >
                        <KeyRound class="size-3.5" />
                        <span>2FA activo</span>
                    </Badge>
                </div>
            </CardContent>
        </Card>

        <div class="grid gap-6 lg:grid-cols-2">
            <!-- Datos personales y de contacto -->
            <Card>
                <CardHeader>
                    <div class="flex items-center gap-2">
                        <User class="size-4 text-muted-foreground" />
                        <CardTitle class="text-base"
                            >Información personal y contacto</CardTitle
                        >
                    </div>
                    <CardDescription>
                        Datos registrados en la ficha del usuario
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <dl class="grid gap-4 text-sm sm:grid-cols-2">
                        <div>
                            <dt
                                class="flex items-center gap-1.5 text-xs text-muted-foreground"
                            >
                                <Mail class="size-3.5" />
                                <span>Correo electrónico</span>
                            </dt>
                            <dd
                                class="mt-0.5 font-medium break-all text-foreground"
                            >
                                {{ usuario.email }}
                            </dd>
                        </div>

                        <div>
                            <dt
                                class="flex items-center gap-1.5 text-xs text-muted-foreground"
                            >
                                <Phone class="size-3.5" />
                                <span>Teléfono</span>
                            </dt>
                            <dd class="mt-0.5 font-medium text-foreground">
                                {{ usuario.telefono || 'No registrado' }}
                            </dd>
                        </div>

                        <div>
                            <dt
                                class="flex items-center gap-1.5 text-xs text-muted-foreground"
                            >
                                <Calendar class="size-3.5" />
                                <span>Fecha de nacimiento</span>
                            </dt>
                            <dd class="mt-0.5 font-medium text-foreground">
                                {{
                                    formatearSoloFecha(usuario.fecha_nacimiento)
                                }}
                            </dd>
                        </div>

                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Género
                            </dt>
                            <dd class="mt-0.5 font-medium text-foreground">
                                {{ usuario.genero || 'No especificado' }}
                            </dd>
                        </div>

                        <div class="sm:col-span-2">
                            <dt
                                class="flex items-center gap-1.5 text-xs text-muted-foreground"
                            >
                                <MapPin class="size-3.5" />
                                <span>Ubicación y dirección</span>
                            </dt>
                            <dd class="mt-0.5 font-medium text-foreground">
                                {{
                                    [
                                        usuario.direccion,
                                        usuario.ciudad,
                                        usuario.pais,
                                    ]
                                        .filter(Boolean)
                                        .join(', ') || 'No registrada'
                                }}
                            </dd>
                        </div>
                    </dl>
                </CardContent>
            </Card>

            <!-- Rol, permisos y actividad -->
            <Card>
                <CardHeader>
                    <div class="flex items-center gap-2">
                        <ShieldCheck class="size-4 text-muted-foreground" />
                        <CardTitle class="text-base"
                            >Rol, privilegios y actividad</CardTitle
                        >
                    </div>
                    <CardDescription>
                        Autorizaciones heredadas del rol asignado
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-5">
                    <div v-if="puedeCambiarRol" class="grid gap-2">
                        <Label for="rol-ficha">Rol asignado</Label>
                        <div class="flex flex-col gap-2 sm:flex-row">
                            <Select v-model="idRolSeleccionado">
                                <SelectTrigger
                                    id="rol-ficha"
                                    class="w-full"
                                    data-test="selector-rol"
                                >
                                    <SelectValue
                                        placeholder="Selecciona un rol"
                                    />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="rol in roles"
                                        :key="rol.id_rol"
                                        :value="String(rol.id_rol)"
                                    >
                                        {{ rol.nombre }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <Button
                                type="button"
                                :disabled="!cambiaRol"
                                data-test="cambiar-rol-button"
                                @click="pedirConfirmacionDeRol"
                            >
                                Cambiar rol
                            </Button>
                        </div>
                    </div>

                    <div class="grid gap-4 text-sm sm:grid-cols-2">
                        <div class="rounded-lg border bg-muted/20 p-3">
                            <p class="text-xs text-muted-foreground">
                                Reservas asociadas
                            </p>
                            <p class="mt-1 text-xl font-semibold">
                                {{ usuario.reservas_count ?? 0 }}
                            </p>
                        </div>

                        <div class="rounded-lg border bg-muted/20 p-3">
                            <p class="text-xs text-muted-foreground">
                                Notificaciones recibidas
                            </p>
                            <p class="mt-1 text-xl font-semibold">
                                {{ usuario.notificaciones_count ?? 0 }}
                            </p>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <p class="text-xs font-medium text-muted-foreground">
                            Descripción del rol ({{
                                usuario.rol?.tipo_rol ?? 'Sin tipo'
                            }})
                        </p>
                        <p class="text-sm text-foreground">
                            {{
                                usuario.rol?.descripcion ||
                                'Sin descripción registrada para este rol.'
                            }}
                        </p>
                    </div>

                    <div class="space-y-2">
                        <p class="text-xs font-medium text-muted-foreground">
                            Permisos efectivos
                        </p>

                        <div
                            v-if="usuario.rol?.tipo_rol === 'Administrador'"
                            class="rounded-lg border border-purple-200 bg-purple-50/70 px-3 py-2 text-xs text-purple-800 dark:border-purple-500/30 dark:bg-purple-500/10 dark:text-purple-200"
                        >
                            Este usuario posee el rol de
                            <strong>Administrador</strong> y cuenta con
                            autorización completa sobre todos los módulos del
                            sistema.
                        </div>

                        <div
                            v-else-if="permisosRol.length > 0"
                            class="flex flex-wrap gap-1.5"
                        >
                            <Badge
                                v-for="permiso in permisosRol"
                                :key="permiso"
                                variant="secondary"
                                class="font-mono text-xs"
                            >
                                {{ permiso }}
                            </Badge>
                        </div>

                        <p v-else class="text-xs text-muted-foreground">
                            Sin permisos administrativos adicionales (acceso
                            estándar de cliente/turista).
                        </p>
                    </div>
                </CardContent>
            </Card>
        </div>

        <DesactivarUsuarioDialog
            v-model:open="dialogoDesactivarAbierto"
            :usuario="usuario"
        />

        <!-- Confirmación del cambio de rol -->
        <Dialog v-model:open="dialogoRolAbierto">
            <DialogContent>
                <Form
                    v-bind="update.form.patch(usuario.id_usuario)"
                    :options="{ preserveScroll: true }"
                    class="space-y-6"
                    @success="dialogoRolAbierto = false"
                    v-slot="{ errors, processing }"
                >
                    <input
                        type="hidden"
                        name="id_rol"
                        :value="idRolSeleccionado"
                    />

                    <DialogHeader class="space-y-3">
                        <DialogTitle
                            >¿Cambiar el rol de {{ usuario.name }}?</DialogTitle
                        >
                        <DialogDescription>
                            Pasará de
                            <strong class="text-foreground">{{
                                cambioDeRol.anterior
                            }}</strong>
                            a
                            <strong class="text-foreground">{{
                                cambioDeRol.nuevo
                            }}</strong
                            >. Los permisos nuevos se aplican de inmediato.
                        </DialogDescription>
                    </DialogHeader>

                    <Alert v-if="esUsuarioActual" variant="destructive">
                        <ShieldCheck />
                        <AlertDescription>
                            Estás cambiando tu propio rol: puedes perder el
                            acceso a la administración.
                        </AlertDescription>
                    </Alert>

                    <InputError :message="errors.id_rol" />

                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button type="button" variant="secondary">
                                Cancelar
                            </Button>
                        </DialogClose>

                        <Button
                            type="submit"
                            :disabled="processing"
                            data-test="confirmar-cambio-rol"
                        >
                            {{
                                processing ? 'Guardando...' : 'Confirmar cambio'
                            }}
                        </Button>
                    </DialogFooter>
                </Form>
            </DialogContent>
        </Dialog>
    </div>
</template>
