<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import PoliticaPrivacidad from '@/components/PoliticaPrivacidad.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { edit, exportar } from '@/routes/privacidad';
import { edit as perfil } from '@/routes/profile';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Privacidad',
                href: edit(),
            },
        ],
    },
});

defineProps<{
    consentimientos: {
        id_consentimiento: number;
        version: string;
        aceptado_en: string;
    }[];
}>();

const formatear = (fecha: string): string =>
    new Date(fecha).toLocaleString('es-EC', {
        dateStyle: 'long',
        timeStyle: 'short',
    });
</script>

<template>
    <Head title="Privacidad" />

    <h1 class="sr-only">Privacidad</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            title="Tus datos personales"
            description="Ejerce tus derechos sobre la información de tu cuenta"
        />

        <div class="space-y-3">
            <Button variant="outline" as-child>
                <!-- Enlace normal: es una descarga, no una visita de Inertia. -->
                <a :href="exportar.url()" download data-test="descargar-datos">
                    <Download class="size-4" />
                    Descargar mis datos
                </a>
            </Button>
            <p class="text-sm text-muted-foreground">
                Para corregir o actualizar tus datos, o dar de baja tu cuenta,
                ve a <TextLink :href="perfil()">tu perfil</TextLink>.
            </p>
        </div>

        <div class="space-y-2">
            <h2 class="font-medium">Aceptaciones registradas</h2>
            <ul
                v-if="consentimientos.length > 0"
                class="space-y-1 text-sm text-muted-foreground"
            >
                <li
                    v-for="consentimiento in consentimientos"
                    :key="consentimiento.id_consentimiento"
                >
                    Versión {{ consentimiento.version }} ·
                    {{ formatear(consentimiento.aceptado_en) }}
                </li>
            </ul>
            <p v-else class="text-sm text-muted-foreground">
                Todavía no has aceptado la política vigente.
            </p>
        </div>

        <div class="space-y-2">
            <h2 class="font-medium">Política de protección de datos</h2>
            <PoliticaPrivacidad />
        </div>
    </div>
</template>
