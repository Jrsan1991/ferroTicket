<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div class="grid min-h-svh bg-background lg:grid-cols-2">
        <!-- Panel de identidad; en pantallas pequeñas se reemplaza por el encabezado compacto -->
        <div
            class="hidden flex-col justify-between bg-emerald-950 p-10 text-white lg:flex"
        >
            <Link
                :href="home()"
                class="flex w-fit items-center gap-3 rounded-md font-semibold focus-visible:ring-[3px] focus-visible:ring-amber-300 focus-visible:outline-none"
            >
                <AppLogoIcon class="size-8" />
                <span class="text-lg">FerroTicket Libertad</span>
            </Link>

            <div class="max-w-md space-y-4">
                <p class="text-4xl leading-tight font-semibold">
                    Tren de la Libertad
                </p>
                <p class="text-emerald-100">
                    Reserva tu viaje por la ruta ferroviaria y descubre los
                    atractivos turísticos del camino.
                </p>
                <p
                    class="flex items-center gap-3 text-sm font-medium text-amber-300"
                >
                    <span>Ibarra</span>
                    <span
                        aria-hidden="true"
                        class="h-px flex-1 border-t-2 border-dashed border-amber-300/70"
                    />
                    <span>Salinas</span>
                </p>
            </div>

            <p class="text-sm text-emerald-200">
                Sistema de gestión ferroviaria y articulación turística
            </p>
        </div>

        <main class="flex flex-col items-center justify-center p-6 md:p-10">
            <div class="flex w-full max-w-sm flex-col gap-8">
                <div class="flex flex-col items-center gap-4">
                    <Link
                        :href="home()"
                        class="flex flex-col items-center gap-2 rounded-md font-semibold focus-visible:ring-[3px] focus-visible:ring-ring focus-visible:outline-none lg:hidden"
                    >
                        <span
                            class="flex size-12 items-center justify-center rounded-xl bg-emerald-950 text-white"
                        >
                            <AppLogoIcon class="size-7" />
                        </span>
                        <span class="text-sm">Tren de la Libertad</span>
                    </Link>
                    <div class="space-y-2 text-center">
                        <h1 class="text-2xl font-semibold">{{ title }}</h1>
                        <p class="text-sm text-muted-foreground">
                            {{ description }}
                        </p>
                    </div>
                </div>

                <slot />
            </div>
        </main>
    </div>
</template>
