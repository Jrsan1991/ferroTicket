<script setup lang="ts">
import { Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { ArrowLeft, BadgeCheck } from '@lucide/vue';
import { watchEffect } from 'vue';
import {
    index,
    show,
} from '@/actions/App/Http/Controllers/AtractivoTuristicoController';
import { show as mostrarRuta } from '@/actions/App/Http/Controllers/RutaFerroviariaController';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type { AtractivoDetalle, BreadcrumbItem } from '@/types';

type Props = {
    atractivo: AtractivoDetalle;
};

const props = defineProps<Props>();

// Actualiza las migas de pan con el nombre del atractivo actual.
watchEffect(() => {
    setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
        breadcrumbs: [
            { title: 'Atractivos', href: index() },
            {
                title: props.atractivo.nombre_emprendimiento,
                href: show(props.atractivo.id_atractivo),
            },
        ],
    });
});
</script>

<template>
    <div
        class="mx-auto flex h-full w-full max-w-4xl flex-1 flex-col gap-6 rounded-xl p-4 md:p-6"
    >
        <Head :title="atractivo.nombre_emprendimiento" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                :title="atractivo.nombre_emprendimiento"
                :description="atractivo.categoria"
            />
            <Button variant="outline" size="sm" as-child>
                <Link :href="index()">
                    <ArrowLeft class="size-4" />
                    <span>Volver al listado</span>
                </Link>
            </Button>
        </div>

        <Card>
            <CardHeader>
                <CardTitle class="flex items-center gap-2 text-base">
                    Detalle
                    <Badge
                        v-if="atractivo.acreditado_oficial"
                        variant="secondary"
                    >
                        <BadgeCheck class="size-3.5" />
                        Acreditado oficialmente
                    </Badge>
                </CardTitle>
            </CardHeader>
            <CardContent class="space-y-4 text-sm">
                <p class="whitespace-pre-line">{{ atractivo.descripcion }}</p>
                <div
                    v-if="atractivo.usuario"
                    class="flex justify-between border-t pt-3"
                >
                    <span class="text-muted-foreground">Responsable</span>
                    <span
                        >{{ atractivo.usuario.nombre }}
                        {{ atractivo.usuario.apellido }}</span
                    >
                </div>
                <div
                    v-if="atractivo.ruta"
                    class="flex justify-between border-t pt-3"
                >
                    <span class="text-muted-foreground">Ruta</span>
                    <Link
                        :href="mostrarRuta(atractivo.ruta.id_ruta)"
                        class="underline-offset-4 hover:underline"
                    >
                        {{ atractivo.ruta.codigo_ruta }} ·
                        {{ atractivo.ruta.nombre }}
                    </Link>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
