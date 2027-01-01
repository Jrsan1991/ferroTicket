<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import {
    edit,
    update,
} from '@/actions/App/Http/Controllers/MatrizPermisoController';
import { index } from '@/actions/App/Http/Controllers/RolController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import type { RolGestionado } from '@/types';

type RolMatriz = Pick<
    RolGestionado,
    'id_rol' | 'nombre' | 'tipo_rol' | 'permisos'
>;

type Props = {
    roles: RolMatriz[];
    permisosDisponibles: string[];
    puedeGestionar: boolean;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Roles', href: index() },
            { title: 'Matriz de permisos', href: edit() },
        ],
    },
});

const NOMBRES_MODULOS: Record<string, string> = {
    atractivos: 'Atractivos turísticos',
    bitacora: 'Bitácora de auditoría',
    boletos: 'Boletos',
    incidencias: 'Incidencias',
    notificaciones: 'Notificaciones',
    pagos: 'Pagos',
    reportes: 'Reportes',
    reservas: 'Reservas',
    roles: 'Roles',
    rutas: 'Rutas ferroviarias',
    tarifas: 'Tarifas',
    usuarios: 'Usuarios',
    validaciones: 'Validación de abordaje',
    ventas: 'Taquilla y ventas',
    viajes: 'Viajes',
};

const formulario = useForm({
    matriz: Object.fromEntries(
        props.roles.map((rol) => [rol.id_rol, [...(rol.permisos ?? [])]]),
    ) as Record<number, string[]>,
});

// Filas agrupadas por módulo; cada permiso es una acción "módulo.acción".
const modulos = computed(() => {
    const grupos: Record<string, { clave: string; accion: string }[]> = {};

    for (const clave of props.permisosDisponibles) {
        const [modulo, accion] = clave.split('.');
        (grupos[modulo] ??= []).push({ clave, accion });
    }

    return Object.entries(grupos).map(([modulo, acciones]) => ({
        nombre: NOMBRES_MODULOS[modulo] ?? modulo,
        acciones,
    }));
});

function esAdministrador(rol: RolMatriz): boolean {
    return rol.tipo_rol === 'Administrador';
}

function concede(rol: RolMatriz, clave: string): boolean {
    return (
        esAdministrador(rol) || formulario.matriz[rol.id_rol].includes(clave)
    );
}

function alternar(rol: RolMatriz, clave: string, activo: boolean): void {
    const actuales = formulario.matriz[rol.id_rol];

    formulario.matriz[rol.id_rol] = activo
        ? [...actuales, clave]
        : actuales.filter((permiso) => permiso !== clave);
}

function guardar(): void {
    formulario.submit(update(), { preserveScroll: true });
}

// Los errores llegan por casilla (matriz.3.0); se muestra el primero.
const primerError = computed(() => Object.values(formulario.errors)[0]);
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
        <Head title="Matriz de permisos" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                title="Matriz de permisos"
                description="Módulos y acciones que puede realizar cada perfil. Los administradores tienen acceso total."
            />

            <div v-if="puedeGestionar" class="flex items-center gap-3">
                <span
                    v-if="formulario.isDirty"
                    class="text-sm text-muted-foreground"
                >
                    Cambios sin guardar
                </span>
                <Button
                    :disabled="!formulario.isDirty || formulario.processing"
                    data-test="guardar-matriz"
                    @click="guardar"
                >
                    {{
                        formulario.processing ? 'Guardando…' : 'Guardar cambios'
                    }}
                </Button>
            </div>
        </div>

        <InputError :message="primerError" />

        <Card>
            <CardContent class="p-0">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <caption class="sr-only">
                            Permisos por rol
                        </caption>
                        <thead class="border-b bg-muted/40">
                            <tr>
                                <th
                                    scope="col"
                                    class="sticky left-0 z-10 bg-muted px-4 py-3 text-left"
                                >
                                    Acción
                                </th>
                                <th
                                    v-for="rol in roles"
                                    :key="rol.id_rol"
                                    scope="col"
                                    class="px-3 py-3 text-center font-medium"
                                >
                                    {{ rol.nombre }}
                                </th>
                            </tr>
                        </thead>
                        <tbody
                            v-for="modulo in modulos"
                            :key="modulo.nombre"
                            class="divide-y border-b"
                        >
                            <tr class="bg-muted/20">
                                <th
                                    scope="rowgroup"
                                    :colspan="roles.length + 1"
                                    class="px-4 py-2 text-left text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                                >
                                    <span class="sticky left-4">{{
                                        modulo.nombre
                                    }}</span>
                                </th>
                            </tr>
                            <tr
                                v-for="permiso in modulo.acciones"
                                :key="permiso.clave"
                                class="hover:bg-muted/30"
                            >
                                <th
                                    scope="row"
                                    class="sticky left-0 z-10 bg-card px-4 py-2.5 text-left font-normal capitalize"
                                >
                                    {{ permiso.accion }}
                                </th>
                                <td
                                    v-for="rol in roles"
                                    :key="rol.id_rol"
                                    class="px-3 py-2.5 text-center"
                                >
                                    <Checkbox
                                        :model-value="
                                            concede(rol, permiso.clave)
                                        "
                                        :disabled="
                                            !puedeGestionar ||
                                            esAdministrador(rol)
                                        "
                                        :aria-label="`${rol.nombre}: ${permiso.accion} en ${modulo.nombre}`"
                                        :data-test="`matriz-${rol.id_rol}-${permiso.clave}`"
                                        @update:model-value="
                                            alternar(
                                                rol,
                                                permiso.clave,
                                                $event === true,
                                            )
                                        "
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
