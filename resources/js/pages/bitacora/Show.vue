<script setup lang="ts">
import { Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { watchEffect } from 'vue';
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
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import type { BreadcrumbItem, RegistroBitacora } from '@/types';

type Props = {
    registro: RegistroBitacora;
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

        <Card>
            <CardHeader>
                <CardTitle class="text-base">Origen de la acción</CardTitle>
            </CardHeader>
            <CardContent class="grid gap-3 text-sm sm:grid-cols-2">
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Acción</span>
                    <Badge variant="secondary">{{ registro.accion }}</Badge>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Usuario</span>
                    <span>{{
                        registro.usuario
                            ? `${registro.usuario.nombre} ${registro.usuario.apellido}`
                            : 'Sistema'
                    }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Dirección IP</span>
                    <span class="font-mono text-xs">{{
                        registro.direccion_ip ?? '—'
                    }}</span>
                </div>
                <div class="flex justify-between gap-4 sm:col-span-2">
                    <span class="text-muted-foreground">Navegador</span>
                    <span class="truncate text-xs">{{
                        registro.user_agent ?? '—'
                    }}</span>
                </div>
            </CardContent>
        </Card>

        <div class="grid gap-4 md:grid-cols-2">
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">Valores anteriores</CardTitle>
                </CardHeader>
                <CardContent>
                    <pre
                        class="max-h-96 overflow-auto rounded-md bg-muted p-3 text-xs"
                        data-test="valores-anteriores"
                        >{{ formatearValores(registro.valores_anteriores) }}</pre
                    >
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
                        >{{ formatearValores(registro.valores_nuevos) }}</pre
                    >
                </CardContent>
            </Card>
        </div>
    </div>
</template>
