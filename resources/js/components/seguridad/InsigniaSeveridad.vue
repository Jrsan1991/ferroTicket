<script setup lang="ts">
import { CircleAlert, Info, OctagonAlert, TriangleAlert } from '@lucide/vue';
import type { SeveridadAlerta } from '@/types';

// La severidad nunca se distingue solo por color: lleva icono y nombre.
defineProps<{ severidad: SeveridadAlerta }>();

const ESTILOS = {
    Baja: { icono: Info, clase: 'text-muted-foreground' },
    Media: { icono: CircleAlert, clase: 'text-amber-600 dark:text-amber-400' },
    Alta: {
        icono: TriangleAlert,
        clase: 'text-orange-600 dark:text-orange-400',
    },
    Crítica: { icono: OctagonAlert, clase: 'text-red-600 dark:text-red-400' },
} as const;
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-md border px-2 py-0.5 text-xs font-medium whitespace-nowrap"
    >
        <component
            :is="ESTILOS[severidad].icono"
            class="size-3.5"
            :class="ESTILOS[severidad].clase"
        />
        {{ severidad }}
    </span>
</template>
