<script setup lang="ts">
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import { ImageOff, Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import { show as comprar } from '@/actions/App/Http/Controllers/CompraController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    etiquetaCategoria,
    formatearFechaHora,
    formatearHora,
} from '@/lib/compra';
import { formatearMoneda } from '@/lib/vigencia';
import { home } from '@/routes';
import { index as catalogo } from '@/routes/catalogo';
import type { TarifaCategoria, ViajeEnVenta } from '@/types';

type ViajeDisponible = ViajeEnVenta & {
    cupos_libres: number;
    capacidad_total: number;
    tarifas: TarifaCategoria[];
};

type Props = {
    viajes: ViajeDisponible[];
    filtros: {
        ruta: number | null;
        fecha: string | null;
        horario: string | null;
    };
    rutas: {
        id_ruta: number;
        nombre: string;
        estacion_origen: string;
        estacion_destino: string;
    }[];
    atractivos: {
        id_atractivo: number;
        nombre_emprendimiento: string;
        categoria: string;
        descripcion: string;
        imagen: string | null;
    }[];
    hoy: string;
};

const props = defineProps<Props>();

// El selector no admite un valor vacío, así que "sin filtro" tiene su propia opción.
const TODAS = 'todas';
const CUALQUIERA = 'cualquiera';

const ruta = ref(props.filtros.ruta ? String(props.filtros.ruta) : TODAS);
const fecha = ref(props.filtros.fecha ?? '');
const horario = ref(props.filtros.horario ?? CUALQUIERA);
const buscando = ref(false);

function buscar(): void {
    router.get(
        home.url(),
        {
            ...(ruta.value !== TODAS && { ruta: ruta.value }),
            ...(fecha.value && { fecha: String(fecha.value) }),
            ...(horario.value !== CUALQUIERA && { horario: horario.value }),
        },
        {
            only: ['viajes', 'filtros'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => (buscando.value = true),
            onFinish: () => (buscando.value = false),
        },
    );
}

function limpiar(): void {
    ruta.value = TODAS;
    fecha.value = '';
    horario.value = CUALQUIERA;
    buscar();
}

// La disponibilidad se actualiza sola mientras la página está abierta.
usePoll(15000, { only: ['viajes'] });

const resumen = computed(() => {
    if (props.viajes.length === 0) {
        return 'No hay viajes con esos filtros.';
    }

    return props.viajes.length === 1
        ? '1 viaje disponible.'
        : `${props.viajes.length} viajes disponibles.`;
});

function etiquetaCupos(cupos: number): string {
    if (cupos === 0) {
        return 'Agotado';
    }

    return cupos === 1 ? '1 asiento libre' : `${cupos} asientos libres`;
}
</script>

<template>
    <div class="mx-auto flex max-w-6xl flex-col gap-10 px-4 py-8">
        <Head title="Viajes del Tren de la Libertad">
            <meta
                name="description"
                content="Consulta los horarios, asientos libres y tarifas del Tren de la Libertad entre Ibarra y Salinas."
            />
        </Head>

        <section class="space-y-4" aria-labelledby="titulo-principal">
            <div class="space-y-2">
                <h1
                    id="titulo-principal"
                    class="text-3xl font-bold md:text-4xl"
                >
                    Viaja en el Tren de la Libertad
                </h1>
                <p class="max-w-2xl text-muted-foreground">
                    Recorre el valle entre Ibarra y Salinas. Elige tu fecha,
                    mira los asientos libres y compra con o sin cuenta.
                </p>
            </div>

            <form
                role="search"
                aria-label="Buscar viajes"
                class="grid gap-4 rounded-xl border p-4 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_auto] lg:items-end"
                @submit.prevent="buscar"
            >
                <div class="grid gap-2">
                    <Label for="filtro-ruta">Ruta</Label>
                    <Select v-model="ruta">
                        <SelectTrigger
                            id="filtro-ruta"
                            class="w-full"
                            data-test="filtro-ruta"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem :value="TODAS">
                                Todas las rutas
                            </SelectItem>
                            <SelectItem
                                v-for="opcion in rutas"
                                :key="opcion.id_ruta"
                                :value="String(opcion.id_ruta)"
                            >
                                {{ opcion.nombre }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div class="grid gap-2">
                    <Label for="filtro-fecha">Fecha</Label>
                    <Input
                        id="filtro-fecha"
                        v-model="fecha"
                        type="date"
                        :min="hoy"
                        data-test="filtro-fecha"
                    />
                </div>

                <div class="grid gap-2">
                    <Label for="filtro-horario">Horario</Label>
                    <Select v-model="horario">
                        <SelectTrigger
                            id="filtro-horario"
                            class="w-full"
                            data-test="filtro-horario"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem :value="CUALQUIERA">
                                Cualquier hora
                            </SelectItem>
                            <SelectItem value="manana">
                                Mañana (antes de las 12:00)
                            </SelectItem>
                            <SelectItem value="tarde">
                                Tarde (12:00 a 18:00)
                            </SelectItem>
                            <SelectItem value="noche">
                                Noche (desde las 18:00)
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div class="flex gap-2">
                    <Button
                        type="submit"
                        :disabled="buscando"
                        data-test="buscar"
                    >
                        <Search class="size-4" aria-hidden="true" />
                        Buscar
                    </Button>
                    <Button type="button" variant="outline" @click="limpiar">
                        Limpiar
                    </Button>
                </div>
            </form>
        </section>

        <section class="space-y-4" aria-labelledby="titulo-viajes">
            <h2 id="titulo-viajes" class="text-2xl font-semibold">
                Próximos viajes
            </h2>
            <p class="text-sm text-muted-foreground" role="status">
                {{ resumen }}
            </p>

            <ul v-if="viajes.length" class="grid gap-4 md:grid-cols-2">
                <li v-for="viaje in viajes" :key="viaje.id_viaje">
                    <Card class="h-full" :data-test="`viaje-${viaje.id_viaje}`">
                        <CardHeader class="space-y-1">
                            <h3 class="text-lg font-semibold">
                                {{ viaje.ruta.estacion_origen }} →
                                {{ viaje.ruta.estacion_destino }}
                            </h3>
                            <p class="text-sm text-muted-foreground">
                                {{
                                    formatearFechaHora(viaje.fecha_hora_salida)
                                }}
                                <template v-if="viaje.fecha_hora_llegada">
                                    · llega
                                    {{
                                        formatearHora(viaje.fecha_hora_llegada)
                                    }}
                                </template>
                            </p>
                        </CardHeader>
                        <CardContent class="flex flex-1 flex-col gap-4">
                            <Badge
                                :variant="
                                    viaje.cupos_libres > 0
                                        ? 'secondary'
                                        : 'destructive'
                                "
                                class="w-fit"
                                data-test="cupos-libres"
                            >
                                {{ etiquetaCupos(viaje.cupos_libres) }}
                            </Badge>

                            <dl
                                v-if="viaje.tarifas.length"
                                class="flex flex-wrap gap-x-6 gap-y-1 text-sm"
                            >
                                <div
                                    v-for="tarifa in viaje.tarifas"
                                    :key="tarifa.tipo_pasajero"
                                    class="flex gap-2"
                                >
                                    <dt class="text-muted-foreground">
                                        {{
                                            etiquetaCategoria(
                                                tarifa.tipo_pasajero,
                                            )
                                        }}
                                    </dt>
                                    <dd class="font-medium">
                                        {{ formatearMoneda(tarifa.precio) }}
                                    </dd>
                                </div>
                            </dl>
                            <p v-else class="text-sm text-muted-foreground">
                                Las tarifas de este viaje aún no se publican.
                            </p>

                            <div class="mt-auto">
                                <Button
                                    v-if="
                                        viaje.cupos_libres > 0 &&
                                        viaje.tarifas.length
                                    "
                                    as-child
                                >
                                    <Link :href="comprar(viaje.id_viaje)">
                                        Reservar
                                        <span class="sr-only">
                                            el viaje del
                                            {{
                                                formatearFechaHora(
                                                    viaje.fecha_hora_salida,
                                                )
                                            }}
                                        </span>
                                    </Link>
                                </Button>
                                <Button v-else disabled>
                                    {{
                                        viaje.cupos_libres === 0
                                            ? 'Sin cupos'
                                            : 'No disponible'
                                    }}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                </li>
            </ul>
        </section>

        <section class="space-y-4" aria-labelledby="titulo-turismo">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <h2 id="titulo-turismo" class="text-2xl font-semibold">
                    Turismo en el recorrido
                </h2>
                <Button variant="outline" size="sm" as-child>
                    <Link :href="catalogo()">Ver catálogo turístico</Link>
                </Button>
            </div>

            <p v-if="atractivos.length === 0" class="text-muted-foreground">
                Pronto publicaremos los emprendimientos del recorrido.
            </p>
            <ul v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <li
                    v-for="atractivo in atractivos"
                    :key="atractivo.id_atractivo"
                >
                    <Card class="h-full overflow-hidden pt-0">
                        <img
                            v-if="atractivo.imagen"
                            :src="atractivo.imagen"
                            :alt="`Foto de ${atractivo.nombre_emprendimiento}`"
                            class="h-40 w-full object-cover"
                            loading="lazy"
                        />
                        <div
                            v-else
                            class="flex h-40 items-center justify-center bg-muted"
                        >
                            <ImageOff
                                class="size-8 text-muted-foreground"
                                aria-hidden="true"
                            />
                        </div>
                        <CardHeader class="space-y-2">
                            <Badge variant="secondary" class="w-fit">
                                {{ atractivo.categoria }}
                            </Badge>
                            <h3 class="font-semibold">
                                {{ atractivo.nombre_emprendimiento }}
                            </h3>
                        </CardHeader>
                        <CardContent>
                            <p class="line-clamp-3 text-sm">
                                {{ atractivo.descripcion }}
                            </p>
                        </CardContent>
                    </Card>
                </li>
            </ul>
        </section>
    </div>
</template>
