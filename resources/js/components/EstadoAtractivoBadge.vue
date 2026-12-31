<script setup lang="ts">
import { BadgeCheck, Ban, Clock } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import type { EstadoAtractivo } from '@/types';

defineProps<{ estado: EstadoAtractivo }>();

const ESTILOS = {
    Pendiente: {
        icono: Clock,
        clase: 'bg-amber-100 text-amber-900 dark:bg-amber-500/20 dark:text-amber-200',
    },
    Autorizado: {
        icono: BadgeCheck,
        clase: 'bg-emerald-100 text-emerald-900 dark:bg-emerald-500/20 dark:text-emerald-200',
    },
    Inactivo: { icono: Ban, clase: 'bg-muted text-muted-foreground' },
};
</script>

<template>
    <Badge variant="secondary" class="shrink-0" :class="ESTILOS[estado].clase">
        <component :is="ESTILOS[estado].icono" class="size-3.5" />
        {{ estado }}
    </Badge>
</template>
