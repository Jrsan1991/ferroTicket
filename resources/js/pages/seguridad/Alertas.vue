<script setup lang="ts">
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import { Eye, ShieldCheck } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import InsigniaSeveridad from '@/components/seguridad/InsigniaSeveridad.vue';
import ReglaDeteccion from '@/components/seguridad/ReglaDeteccion.vue';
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
import { index, show } from '@/routes/alertas';
import type { AlertaSeguridad, Paginado, ReglaAlerta } from '@/types';

type Props = {
    alertas: Paginado<AlertaSeguridad>;
    filtros: { estado: string | null; severidad: string | null };
    estados: string[];
    severidades: string[];
    resumen: Record<string, number>;
    reglas: ReglaAlerta[];
    puedeConfigurar: boolean;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Alertas de seguridad', href: index() }],
    },
});

const TODOS = 'TODOS';

// Una alerta nueva aparece sola, sin recargar la página.
usePoll(30_000, { only: ['alertas', 'resumen', 'alertasNuevas'] });

function filtrar(campo: 'estado' | 'severidad', valor: string): void {
    const filtros = {
        ...props.filtros,
        [campo]: valor === TODOS ? null : valor,
    };

    router.get(
        index.url(),
        Object.fromEntries(
            Object.entries(filtros).filter(([, elegido]) => elegido !== null),
        ) as Record<string, string>,
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function fechaHora(fecha: string): string {
    return new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'short',
        timeStyle: 'short',
    }).format(new Date(fecha));
}

function origen(alerta: AlertaSeguridad): string {
    const persona = alerta.usuario
        ? `${alerta.usuario.nombre} ${alerta.usuario.apellido}`
        : null;

    return [persona, alerta.direccion_ip].filter(Boolean).join(' · ') || '—';
}

function etiquetaEnlace(etiqueta: string): string {
    return etiqueta
        .replace('&laquo; Previous', '« Anterior')
        .replace('Next &raquo;', 'Siguiente »');
}
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
        <Head title="Alertas de seguridad" />

        <Heading
            title="Alertas de seguridad"
            description="Intentos de fuerza bruta, códigos QR alterados, accesos denegados y cambios en la bitácora."
        />

        <div class="grid gap-4 sm:grid-cols-3">
            <Card v-for="estado in estados" :key="estado" class="py-4">
                <CardContent>
                    <p class="text-sm text-muted-foreground">{{ estado }}</p>
                    <p
                        class="mt-1 text-3xl font-semibold"
                        :data-test="`total-${estado}`"
                    >
                        {{ resumen[estado] ?? 0 }}
                    </p>
                </CardContent>
            </Card>
        </div>

        <Card>
            <CardHeader
                class="flex flex-col gap-3 border-b pb-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <CardTitle class="text-base">Alertas</CardTitle>
                <div class="flex flex-col gap-2 sm:flex-row">
                    <Select
                        :model-value="filtros.estado ?? TODOS"
                        @update:model-value="
                            (valor) => filtrar('estado', String(valor))
                        "
                    >
                        <SelectTrigger
                            class="w-full sm:w-44"
                            aria-label="Filtrar por estado"
                            data-test="filtro-estado"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem :value="TODOS"
                                >Todos los estados</SelectItem
                            >
                            <SelectItem
                                v-for="estado in estados"
                                :key="estado"
                                :value="estado"
                                >{{ estado }}</SelectItem
                            >
                        </SelectContent>
                    </Select>
                    <Select
                        :model-value="filtros.severidad ?? TODOS"
                        @update:model-value="
                            (valor) => filtrar('severidad', String(valor))
                        "
                    >
                        <SelectTrigger
                            class="w-full sm:w-44"
                            aria-label="Filtrar por severidad"
                            data-test="filtro-severidad"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem :value="TODOS"
                                >Toda severidad</SelectItem
                            >
                            <SelectItem
                                v-for="severidad in severidades"
                                :key="severidad"
                                :value="severidad"
                                >{{ severidad }}</SelectItem
                            >
                        </SelectContent>
                    </Select>
                </div>
            </CardHeader>
            <CardContent class="p-0">
                <div
                    v-if="alertas.data.length === 0"
                    class="flex flex-col items-center gap-3 px-6 py-14 text-center"
                >
                    <ShieldCheck class="size-8 text-muted-foreground" />
                    <p class="font-medium">No hay alertas para estos filtros</p>
                </div>
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-b bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="px-4 py-3">Severidad</th>
                                <th class="px-4 py-3">Alerta</th>
                                <th class="px-4 py-3">Origen</th>
                                <th class="px-4 py-3 text-right">Veces</th>
                                <th class="px-4 py-3">Última vez</th>
                                <th class="px-4 py-3">Estado</th>
                                <th class="px-4 py-3 text-right">Detalle</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="alerta in alertas.data"
                                :key="alerta.id_alerta"
                                class="hover:bg-muted/30"
                                :data-test="`fila-alerta-${alerta.id_alerta}`"
                            >
                                <td class="px-4 py-3">
                                    <InsigniaSeveridad
                                        :severidad="alerta.severidad"
                                    />
                                </td>
                                <td class="px-4 py-3">
                                    <div class="min-w-52">
                                        <p class="font-medium">
                                            {{ alerta.titulo }}
                                        </p>
                                        <p
                                            class="line-clamp-2 text-xs text-muted-foreground"
                                            :title="alerta.descripcion"
                                        >
                                            {{ alerta.descripcion }}
                                        </p>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-xs">
                                    {{ origen(alerta) }}
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums">
                                    {{ alerta.ocurrencias }}
                                </td>
                                <td
                                    class="px-4 py-3 text-xs whitespace-nowrap text-muted-foreground"
                                >
                                    {{ fechaHora(alerta.ultima_deteccion_en) }}
                                </td>
                                <td class="px-4 py-3">
                                    <Badge
                                        :variant="
                                            alerta.estado === 'Nueva'
                                                ? 'default'
                                                : alerta.estado === 'Resuelta'
                                                  ? 'secondary'
                                                  : 'outline'
                                        "
                                    >
                                        {{ alerta.estado }}
                                    </Badge>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        as-child
                                    >
                                        <Link
                                            :href="show(alerta.id_alerta)"
                                            :data-test="`ver-alerta-${alerta.id_alerta}`"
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
                    v-if="alertas.last_page > 1"
                    class="flex flex-wrap items-center justify-center gap-1 border-t p-4"
                    aria-label="Paginación"
                >
                    <template
                        v-for="(enlace, posicion) in alertas.links"
                        :key="posicion"
                    >
                        <Button
                            v-if="enlace.url"
                            :variant="enlace.active ? 'default' : 'outline'"
                            size="sm"
                            as-child
                        >
                            <Link :href="enlace.url" preserve-scroll>{{
                                etiquetaEnlace(enlace.label)
                            }}</Link>
                        </Button>
                        <Button v-else variant="ghost" size="sm" disabled>{{
                            etiquetaEnlace(enlace.label)
                        }}</Button>
                    </template>
                </nav>
            </CardContent>
        </Card>

        <Card v-if="puedeConfigurar">
            <CardHeader class="border-b pb-4">
                <CardTitle class="text-base">Reglas de detección</CardTitle>
                <CardDescription>
                    Cuántas veces, dentro de qué intervalo, abren una alerta.
                    Los cambios quedan en la bitácora.
                </CardDescription>
            </CardHeader>
            <CardContent class="divide-y p-0">
                <ReglaDeteccion
                    v-for="regla in reglas"
                    :key="regla.id_regla"
                    :regla="regla"
                    :severidades="severidades"
                />
            </CardContent>
        </Card>
    </div>
</template>
