<script setup lang="ts">
import { Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { ArrowLeft, ShieldAlert, ShieldCheck } from '@lucide/vue';
import { computed, watchEffect } from 'vue';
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
import type { BreadcrumbItem, RegistroBitacora } from '@/types';

type Props = {
    registro: RegistroBitacora;
    integro: boolean;
    trazabilidad: RegistroBitacora[];
};

const props = defineProps<Props>();

// Actualiza las migas de pan con el identificador del registro actual.
watchEffect(() => {
    setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
        breadcrumbs: [
            { title: 'Bitácora', href: index() },
            {
                title: `Registro #${props.registro.id_bitacora}`,
                href: show(props.registro.id_bitacora),
            },
        ],
    });
});

// Formatea una fecha ISO en formato legible en español.
function formatearFechaHora(fecha: string): string {
    return new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'medium',
        timeStyle: 'medium',
    }).format(new Date(fecha));
}

// Serializa los valores auditados con sangría para mostrarlos legibles.
function formatearValores(valores: Record<string, unknown> | null): string {
    return valores ? JSON.stringify(valores, null, 2) : 'Sin datos';
}

function formatearCampo(valor: unknown): string {
    if (valor === undefined) {
        return '—';
    }

    return typeof valor === 'string' ? valor : JSON.stringify(valor);
}

// Los campos que cambiaron, cuando el registro guarda el antes y el después.
const cambios = computed(() => {
    const antes = props.registro.valores_anteriores;
    const despues = props.registro.valores_nuevos;

    if (!antes || !despues) {
        return [];
    }

    return [...new Set([...Object.keys(antes), ...Object.keys(despues)])]
        .filter(
            (campo) =>
                campo !== 'updated_at' &&
                JSON.stringify(antes[campo]) !== JSON.stringify(despues[campo]),
        )
        .map((campo) => ({
            campo,
            antes: formatearCampo(antes[campo]),
            despues: formatearCampo(despues[campo]),
        }));
});

function nombreDe(registro: RegistroBitacora): string {
    return registro.usuario
        ? `${registro.usuario.nombre} ${registro.usuario.apellido}`
        : 'Sistema';
}
</script>

<template>
    <div
        class="mx-auto flex h-full w-full max-w-4xl flex-1 flex-col gap-6 rounded-xl p-4 md:p-6"
    >
        <Head :title="`Registro #${registro.id_bitacora}`" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                :title="`${registro.accion} · ${registro.entidad}${registro.id_entidad ? ' #' + registro.id_entidad : ''}`"
                :description="formatearFechaHora(registro.created_at)"
            />
            <Button variant="outline" size="sm" as-child>
                <Link :href="index()">
                    <ArrowLeft class="size-4" />
                    <span>Volver a la bitácora</span>
                </Link>
            </Button>
        </div>

        <div
            class="flex items-start gap-3 rounded-lg border p-4 text-sm"
            :class="integro ? 'border-emerald-600/40' : 'border-red-600/60'"
            data-test="integridad"
        >
            <ShieldCheck
                v-if="integro"
                class="size-5 shrink-0 text-emerald-600 dark:text-emerald-400"
            />
            <ShieldAlert
                v-else
                class="size-5 shrink-0 text-red-600 dark:text-red-400"
            />
            <div class="min-w-0 space-y-1">
                <p class="font-medium">
                    {{
                        integro
                            ? 'Sello íntegro: el registro no se ha alterado.'
                            : 'El sello no coincide: el registro o el anterior fueron alterados.'
                    }}
                </p>
                <p class="font-mono text-xs break-all text-muted-foreground">
                    Sello: {{ registro.hash }}
                </p>
                <p class="font-mono text-xs break-all text-muted-foreground">
                    Anterior: {{ registro.hash_anterior }}
                </p>
            </div>
        </div>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">Origen de la acción</CardTitle>
            </CardHeader>
            <CardContent class="grid gap-3 text-sm sm:grid-cols-2">
                <div class="flex justify-between gap-4">
                    <span class="text-muted-foreground">Módulo</span>
                    <span>{{ registro.modulo }}</span>
                </div>
                <div class="flex justify-between gap-4">
                    <span class="text-muted-foreground">Acción</span>
                    <Badge variant="secondary">{{ registro.accion }}</Badge>
                </div>
                <div class="flex justify-between gap-4">
                    <span class="text-muted-foreground">Usuario</span>
                    <span>{{ nombreDe(registro) }}</span>
                </div>
                <div class="flex justify-between gap-4">
                    <span class="text-muted-foreground">Dirección IP</span>
                    <span class="font-mono text-xs">{{
                        registro.direccion_ip ?? '—'
                    }}</span>
                </div>
                <div class="flex justify-between gap-4 sm:col-span-2">
                    <span class="text-muted-foreground">Navegador</span>
                    <span
                        class="truncate text-xs"
                        :title="registro.user_agent ?? ''"
                    >
                        {{ registro.user_agent ?? '—' }}
                    </span>
                </div>
            </CardContent>
        </Card>

        <Card v-if="cambios.length > 0">
            <CardHeader>
                <CardTitle class="text-base">Qué cambió</CardTitle>
            </CardHeader>
            <CardContent class="overflow-x-auto">
                <table class="w-full text-left text-sm" data-test="cambios">
                    <thead class="border-b text-xs text-muted-foreground">
                        <tr>
                            <th class="py-2 pr-4 font-medium">Campo</th>
                            <th class="py-2 pr-4 font-medium">Antes</th>
                            <th class="py-2 font-medium">Después</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y font-mono text-xs">
                        <tr v-for="cambio in cambios" :key="cambio.campo">
                            <td class="py-2 pr-4 align-top">
                                {{ cambio.campo }}
                            </td>
                            <td
                                class="max-w-64 py-2 pr-4 align-top break-words text-muted-foreground"
                            >
                                {{ cambio.antes }}
                            </td>
                            <td class="max-w-64 py-2 align-top break-words">
                                {{ cambio.despues }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </CardContent>
        </Card>

        <details :open="cambios.length === 0">
            <summary
                class="cursor-pointer text-sm text-muted-foreground hover:text-foreground"
            >
                Datos completos en JSON
            </summary>
            <div class="mt-3 grid gap-4 md:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base"
                            >Valores anteriores</CardTitle
                        >
                    </CardHeader>
                    <CardContent>
                        <pre
                            class="max-h-96 overflow-auto rounded-md bg-muted p-3 text-xs"
                            data-test="valores-anteriores"
                            >{{
                                formatearValores(registro.valores_anteriores)
                            }}</pre>
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Valores nuevos</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <pre
                            class="max-h-96 overflow-auto rounded-md bg-muted p-3 text-xs"
                            data-test="valores-nuevos"
                            >{{
                                formatearValores(registro.valores_nuevos)
                            }}</pre>
                    </CardContent>
                </Card>
            </div>
        </details>

        <Card v-if="trazabilidad.length > 1">
            <CardHeader>
                <CardTitle class="text-base"
                    >Historia de este registro</CardTitle
                >
                <CardDescription>
                    Todo lo anotado sobre {{ registro.entidad }} #{{
                        registro.id_entidad
                    }}, en orden.
                </CardDescription>
            </CardHeader>
            <CardContent class="p-0">
                <ol class="divide-y text-sm">
                    <li
                        v-for="paso in trazabilidad"
                        :key="paso.id_bitacora"
                        class="flex flex-wrap items-center justify-between gap-2 px-6 py-2"
                        :class="
                            paso.id_bitacora === registro.id_bitacora
                                ? 'bg-muted/50'
                                : ''
                        "
                    >
                        <span class="flex items-center gap-2">
                            <Badge variant="secondary">{{ paso.accion }}</Badge>
                            {{ nombreDe(paso) }}
                        </span>
                        <Link
                            :href="show(paso.id_bitacora)"
                            class="text-xs text-muted-foreground underline-offset-4 hover:underline"
                        >
                            {{ formatearFechaHora(paso.created_at) }}
                        </Link>
                    </li>
                </ol>
            </CardContent>
        </Card>
    </div>
</template>
