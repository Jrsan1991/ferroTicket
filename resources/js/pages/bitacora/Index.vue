<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ClipboardList, Download, Eye, ShieldCheck } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import {
    index,
    show,
} from '@/actions/App/Http/Controllers/BitacoraAuditoriaController';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { informe, verificar } from '@/routes/bitacora';
import type { Paginado, RegistroBitacora, UsuarioOpcion } from '@/types';

type Filtros = {
    desde?: string;
    hasta?: string;
    id_usuario?: number;
    modulo?: string;
    accion?: string;
    entidad?: string;
    id_entidad?: number;
    ip?: string;
    orden: 'asc' | 'desc';
};

type Props = {
    registros: Paginado<RegistroBitacora>;
    filtros: Filtros;
    modulos: string[];
    acciones: string[];
    entidades: string[];
    usuarios: UsuarioOpcion[];
    puedeExportar: boolean;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Bitácora', href: index() }],
    },
});

const TODOS = 'TODOS';

function desdeFiltros(filtros: Filtros) {
    return {
        desde: filtros.desde ?? '',
        hasta: filtros.hasta ?? '',
        id_usuario: filtros.id_usuario ? String(filtros.id_usuario) : TODOS,
        modulo: filtros.modulo ?? TODOS,
        accion: filtros.accion ?? TODOS,
        entidad: filtros.entidad ?? TODOS,
        id_entidad: filtros.id_entidad ? String(filtros.id_entidad) : '',
        ip: filtros.ip ?? '',
        orden: filtros.orden,
    };
}

const filtro = reactive(desdeFiltros(props.filtros));

watch(
    () => props.filtros,
    (filtros) => Object.assign(filtro, desdeFiltros(filtros)),
);

const page = usePage();

function visitar(datos: Record<string, string>): void {
    router.get(index.url(), datos, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['registros', 'filtros', 'errors'],
    });
}

function filtrar(): void {
    visitar(
        Object.fromEntries(
            Object.entries(filtro).filter(
                ([, valor]) => valor !== '' && valor !== TODOS,
            ),
        ) as Record<string, string>,
    );
}

// Los archivos salen de los filtros aplicados, no de los que se estén editando.
const consultaAplicada = computed(() =>
    Object.fromEntries(
        Object.entries(props.filtros).filter(([campo]) => campo !== 'orden'),
    ),
);

const verificando = ref(false);

function comprobarIntegridad(): void {
    router.post(
        verificar.url(),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => (verificando.value = true),
            onFinish: () => (verificando.value = false),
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

        <div
            class="flex flex-col justify-between gap-4 lg:flex-row lg:items-start"
        >
            <Heading
                title="Bitácora de auditoría"
                description="Cada registro queda sellado con el anterior: no se puede cambiar ni borrar."
            />
            <div class="flex flex-col gap-1 lg:items-end">
                <div class="flex flex-wrap gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        :disabled="verificando"
                        data-test="verificar-integridad"
                        @click="comprobarIntegridad"
                    >
                        <Spinner v-if="verificando" />
                        <ShieldCheck v-else class="size-4" />
                        Verificar integridad
                    </Button>
                    <template v-if="puedeExportar">
                        <Button
                            v-for="formato in ['pdf', 'csv']"
                            :key="formato"
                            variant="outline"
                            size="sm"
                            as-child
                        >
                            <a
                                :href="
                                    informe.url(formato, {
                                        query: consultaAplicada,
                                    })
                                "
                                :data-test="`informe-${formato}`"
                                download
                            >
                                <Download class="size-4" />
                                {{
                                    formato === 'pdf'
                                        ? 'Informe PDF'
                                        : 'Trazas CSV'
                                }}
                            </a>
                        </Button>
                    </template>
                </div>
                <p v-if="puedeExportar" class="text-xs text-muted-foreground">
                    Los archivos usan los filtros aplicados; sin fechas, el mes
                    en curso.
                </p>
            </div>
        </div>

        <form
            class="grid gap-3 sm:grid-cols-3 lg:grid-cols-5"
            @submit.prevent="filtrar"
        >
            <div class="grid content-start gap-1.5">
                <Label for="filtro-desde">Desde</Label>
                <Input id="filtro-desde" v-model="filtro.desde" type="date" />
                <InputError :message="page.props.errors.desde" />
            </div>
            <div class="grid content-start gap-1.5">
                <Label for="filtro-hasta">Hasta</Label>
                <Input id="filtro-hasta" v-model="filtro.hasta" type="date" />
                <InputError :message="page.props.errors.hasta" />
            </div>
            <div class="grid content-start gap-1.5">
                <Label for="filtro-modulo">Módulo</Label>
                <Select v-model="filtro.modulo">
                    <SelectTrigger
                        id="filtro-modulo"
                        class="w-full"
                        data-test="filtro-modulo"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="TODOS">Todos</SelectItem>
                        <SelectItem
                            v-for="nombre in modulos"
                            :key="nombre"
                            :value="nombre"
                        >
                            {{ nombre }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div class="grid content-start gap-1.5">
                <Label for="filtro-accion">Acción</Label>
                <Select v-model="filtro.accion">
                    <SelectTrigger
                        id="filtro-accion"
                        class="w-full"
                        data-test="filtro-accion"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="TODOS">Todas</SelectItem>
                        <SelectItem
                            v-for="nombre in acciones"
                            :key="nombre"
                            :value="nombre"
                        >
                            {{ nombre }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div class="grid content-start gap-1.5">
                <Label for="filtro-entidad">Entidad</Label>
                <Select v-model="filtro.entidad">
                    <SelectTrigger
                        id="filtro-entidad"
                        class="w-full"
                        data-test="filtro-entidad"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="TODOS">Todas</SelectItem>
                        <SelectItem
                            v-for="nombre in entidades"
                            :key="nombre"
                            :value="nombre"
                        >
                            {{ nombre }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div class="grid content-start gap-1.5">
                <Label for="filtro-id-entidad">N.º de la entidad</Label>
                <Input
                    id="filtro-id-entidad"
                    v-model="filtro.id_entidad"
                    type="number"
                    min="1"
                />
            </div>
            <div class="grid content-start gap-1.5">
                <Label for="filtro-usuario">Usuario</Label>
                <Select v-model="filtro.id_usuario">
                    <SelectTrigger
                        id="filtro-usuario"
                        class="w-full"
                        data-test="filtro-usuario"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="TODOS">Todos</SelectItem>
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
            <div class="grid content-start gap-1.5">
                <Label for="filtro-ip">Dirección IP</Label>
                <Input id="filtro-ip" v-model="filtro.ip" maxlength="45" />
            </div>
            <div class="grid content-start gap-1.5">
                <Label for="filtro-orden">Orden</Label>
                <Select v-model="filtro.orden">
                    <SelectTrigger id="filtro-orden" class="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="desc"
                            >Más recientes primero</SelectItem
                        >
                        <SelectItem value="asc">Cronológico</SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div class="flex items-start gap-2 pt-5">
                <Button type="submit" data-test="filtrar-bitacora"
                    >Filtrar</Button
                >
                <Button type="button" variant="ghost" @click="visitar({})">
                    Limpiar
                </Button>
            </div>
        </form>

        <Card>
            <CardHeader class="border-b pb-4">
                <CardTitle class="text-base">Registros</CardTitle>
                <CardDescription>
                    <template v-if="registros.total > 0">
                        Mostrando {{ registros.from }}–{{ registros.to }} de
                        {{ registros.total }}
                    </template>
                    <template v-else>Sin registros</template>
                </CardDescription>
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
                                <th class="px-4 py-3">Módulo</th>
                                <th class="px-4 py-3">Acción</th>
                                <th class="px-4 py-3">Entidad</th>
                                <th class="px-4 py-3">Usuario</th>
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
                                <td
                                    class="px-4 py-3 align-middle text-xs whitespace-nowrap"
                                >
                                    {{ registro.modulo }}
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
                                <td class="px-4 py-3 align-middle">
                                    {{
                                        registro.usuario
                                            ? `${registro.usuario.nombre} ${registro.usuario.apellido}`
                                            : 'Sistema'
                                    }}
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
