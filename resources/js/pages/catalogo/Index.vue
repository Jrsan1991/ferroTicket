<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Clock, ImageOff, MapPin, Search } from '@lucide/vue';
import { computed, ref } from 'vue';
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
import { home } from '@/routes';
import type { AtractivoPublico } from '@/types';

type Props = {
    atractivos: AtractivoPublico[];
};

const props = defineProps<Props>();

const busqueda = ref('');
const categoria = ref('');

const categorias = computed(() =>
    [...new Set(props.atractivos.map((a) => a.categoria))].sort((a, b) =>
        a.localeCompare(b, 'es'),
    ),
);

const visibles = computed(() => {
    const termino = busqueda.value.trim().toLowerCase();

    return props.atractivos.filter(
        (atractivo) =>
            (!categoria.value || atractivo.categoria === categoria.value) &&
            [
                atractivo.nombre_emprendimiento,
                atractivo.descripcion,
                atractivo.ubicacion ?? '',
                atractivo.ruta,
            ].some((campo) => campo.toLowerCase().includes(termino)),
    );
});
</script>

<template>
    <div class="min-h-screen bg-background text-foreground">
        <Head title="Turismo en el Tren de la Libertad" />

        <header class="border-b">
            <div
                class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-4"
            >
                <Link :href="home()" class="font-semibold">
                    Tren de la Libertad
                </Link>
                <Button variant="outline" size="sm" as-child>
                    <Link :href="home()">Volver al inicio</Link>
                </Button>
            </div>
        </header>

        <main class="mx-auto flex max-w-6xl flex-col gap-6 px-4 py-8">
            <div class="space-y-2">
                <h1 class="text-2xl font-bold md:text-3xl">
                    Turismo y emprendimientos
                </h1>
                <p class="text-muted-foreground">
                    Lugares y servicios autorizados a lo largo del recorrido.
                </p>
            </div>

            <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                <div class="relative w-full sm:w-80">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        v-model="busqueda"
                        type="search"
                        placeholder="Buscar por nombre o lugar..."
                        aria-label="Buscar emprendimientos"
                        class="pl-9"
                        data-test="buscar-catalogo"
                    />
                </div>
                <div
                    v-if="categorias.length > 1"
                    class="flex flex-wrap gap-2"
                    role="group"
                    aria-label="Filtrar por categoría"
                >
                    <Button
                        size="sm"
                        :variant="categoria === '' ? 'default' : 'outline'"
                        :aria-pressed="categoria === ''"
                        @click="categoria = ''"
                    >
                        Todas
                    </Button>
                    <Button
                        v-for="opcion in categorias"
                        :key="opcion"
                        size="sm"
                        :variant="categoria === opcion ? 'default' : 'outline'"
                        :aria-pressed="categoria === opcion"
                        @click="categoria = opcion"
                    >
                        {{ opcion }}
                    </Button>
                </div>
            </div>

            <p
                v-if="visibles.length === 0"
                class="rounded-xl border px-6 py-14 text-center text-muted-foreground"
            >
                {{
                    atractivos.length === 0
                        ? 'Pronto publicaremos los emprendimientos del recorrido.'
                        : 'No hay resultados con esos filtros.'
                }}
            </p>

            <div v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <Card
                    v-for="atractivo in visibles"
                    :key="atractivo.id_atractivo"
                    class="overflow-hidden pt-0"
                    :data-test="`ficha-${atractivo.id_atractivo}`"
                >
                    <img
                        v-if="atractivo.imagenes_urls.length"
                        :src="atractivo.imagenes_urls[0]"
                        :alt="`Foto de ${atractivo.nombre_emprendimiento}`"
                        class="h-44 w-full object-cover"
                        loading="lazy"
                    />
                    <div
                        v-else
                        class="flex h-44 items-center justify-center bg-muted"
                    >
                        <ImageOff class="size-8 text-muted-foreground" />
                    </div>
                    <CardHeader>
                        <Badge variant="secondary" class="w-fit">
                            {{ atractivo.categoria }}
                        </Badge>
                        <CardTitle class="text-base">
                            {{ atractivo.nombre_emprendimiento }}
                        </CardTitle>
                        <CardDescription>{{ atractivo.ruta }}</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-3 text-sm">
                        <p class="whitespace-pre-line">
                            {{ atractivo.descripcion }}
                        </p>
                        <p
                            v-if="atractivo.ubicacion"
                            class="flex items-start gap-2 text-muted-foreground"
                        >
                            <MapPin class="mt-0.5 size-4 shrink-0" />
                            {{ atractivo.ubicacion }}
                        </p>
                        <p
                            v-if="atractivo.horario"
                            class="flex items-start gap-2 text-muted-foreground"
                        >
                            <Clock class="mt-0.5 size-4 shrink-0" />
                            {{ atractivo.horario }}
                        </p>
                        <div
                            v-if="atractivo.imagenes_urls.length > 1"
                            class="flex flex-wrap gap-2"
                        >
                            <a
                                v-for="(
                                    url, indice
                                ) in atractivo.imagenes_urls.slice(1)"
                                :key="url"
                                :href="url"
                                target="_blank"
                                rel="noopener"
                            >
                                <img
                                    :src="url"
                                    :alt="`Foto ${indice + 2} de ${atractivo.nombre_emprendimiento}`"
                                    class="size-14 rounded-md object-cover"
                                    loading="lazy"
                                />
                            </a>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </main>
    </div>
</template>
