<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ClipboardList, Eye } from '@lucide/vue';
import { ref } from 'vue';
import {
    index,
    show,
} from '@/actions/App/Http/Controllers/BitacoraAuditoriaController';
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
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { Paginado, RegistroBitacora, UsuarioOpcion } from '@/types';

type Props = {
    registros: Paginado<RegistroBitacora>;
    filtros: { entidad: string | null; id_usuario: string | number | null };
    entidades: string[];
    usuarios: UsuarioOpcion[];
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Bitácora', href: index() }],
    },
});

const TODOS = 'TODOS';

const entidad = ref<string>(props.filtros.entidad ?? TODOS);
const usuario = ref<string>(
    props.filtros.id_usuario ? String(props.filtros.id_usuario) : TODOS,
);

// Aplica los filtros seleccionados recargando solo los registros.
function filtrar(): void {
    router.get(
        index.url(),
        {
            entidad: entidad.value === TODOS ? undefined : entidad.value,
            id_usuario: usuario.value === TODOS ? undefined : usuario.value,
        },
        {
            preserveState: true,
            preserveScroll: true,
            only: ['registros', 'filtros'],
        },
    );
}

// Formatea una fecha ISO en formato legible en español.
function formatearFechaHora(fecha: string): string {
    return new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'medium',
        timeStyle: 'medium',
    }).format(new Date(fecha));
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
        <Head title="Bitácora de auditoría" />

        <Heading
            title="Bitácora de auditoría"
            description="Historial de acciones realizadas sobre los datos del sistema. Solo lectura."
        />

        <Card>
            <CardHeader class="border-b pb-4">
                <div
                    class="flex flex-col justify-between gap-4 md:flex-row md:items-center"
                >
                    <div>
                        <CardTitle class="text-base">Registros</CardTitle>
                        <CardDescription>
                            <template v-if="registros.total > 0">
                                Mostrando {{ registros.from }}–{{
                                    registros.to
                                }}
                                de {{ registros.total }}
                            </template>
                            <template v-else>Sin registros</template>
                        </CardDescription>
                    </div>

                    <div
                        class="flex flex-col gap-3 sm:flex-row sm:items-center"
                    >
                        <Select v-model="entidad" @update:model-value="filtrar">
                            <SelectTrigger
                                class="w-full sm:w-48"
                                aria-label="Filtrar por entidad"
                                data-test="filtro-entidad"
                            >
                                <SelectValue placeholder="Entidad" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem :value="TODOS"
                                    >Todas las entidades</SelectItem
                                >
                                <SelectItem
                                    v-for="nombre in entidades"
                                    :key="nombre"
                                    :value="nombre"
                                >
                                    {{ nombre }}
                                </SelectItem>
                            </SelectContent>
                        </Select>

                        <Select v-model="usuario" @update:model-value="filtrar">
                            <SelectTrigger
                                class="w-full sm:w-56"
                                aria-label="Filtrar por usuario"
                                data-test="filtro-usuario"
                            >
                                <SelectValue placeholder="Usuario" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem :value="TODOS"
                                    >Todos los usuarios</SelectItem
                                >
                                <SelectItem
                                    v-for="u in usuarios"
                                    :key="u.id_usuario"
                                    :value="String(u.id_usuario)"
                                >
                                    {{ u.apellido }} {{ u.nombre }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>
            </CardHeader>

            <CardContent class="p-0">
                <div
                    v-if="registros.data.length === 0"
                    class="flex flex-col items-center justify-center gap-3 px-6 py-14 text-center"
                >
                    <div
                        class="flex size-12 items-center justify-center rounded-full bg-muted"
                    >
                        <ClipboardList class="size-6 text-muted-foreground" />
                    </div>
                    <p class="font-medium text-foreground">
                        No hay registros para estos filtros
                    </p>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-b bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="px-4 py-3">Fecha</th>
                                <th class="px-4 py-3">Usuario</th>
                                <th class="px-4 py-3">Acción</th>
                                <th class="px-4 py-3">Entidad</th>
                                <th class="px-4 py-3">IP</th>
                                <th class="px-4 py-3 text-right">Detalle</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="registro in registros.data"
                                :key="registro.id_bitacora"
                                class="transition-colors hover:bg-muted/30"
                                :data-test="`fila-registro-${registro.id_bitacora}`"
                            >
                                <td
                                    class="px-4 py-3 align-middle text-xs whitespace-nowrap text-muted-foreground"
                                >
                                    {{
                                        formatearFechaHora(registro.created_at)
                                    }}
                                </td>
                                <td class="px-4 py-3 align-middle">
                                    {{
                                        registro.usuario
                                            ? `${registro.usuario.nombre} ${registro.usuario.apellido}`
                                            : 'Sistema'
                                    }}
                                </td>
                                <td class="px-4 py-3 align-middle">
                                    <Badge variant="secondary">{{
                                        registro.accion
                                    }}</Badge>
                                </td>
                                <td class="px-4 py-3 align-middle">
                                    {{ registro.entidad }}
                                    <span
                                        v-if="registro.id_entidad"
                                        class="text-xs text-muted-foreground"
                                    >
                                        #{{ registro.id_entidad }}
                                    </span>
                                </td>
                                <td
                                    class="px-4 py-3 align-middle font-mono text-xs"
                                >
                                    {{ registro.direccion_ip ?? '—' }}
                                </td>
                                <td class="px-4 py-3 text-right align-middle">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        as-child
                                    >
                                        <Link
                                            :href="show(registro.id_bitacora)"
                                            :data-test="`ver-registro-${registro.id_bitacora}`"
                                        >
                                            <Eye class="size-3.5" />
                                            <span>Ver</span>
                                        </Link>
                                    </Button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <nav
                    v-if="registros.last_page > 1"
                    class="flex flex-wrap items-center justify-center gap-1 border-t p-4"
                    aria-label="Paginación"
                >
                    <template
                        v-for="(enlace, posicion) in registros.links"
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
                                :only="['registros']"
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
    </div>
</template>
