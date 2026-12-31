<script setup lang="ts">
import { Badge } from '@/components/ui/badge';

defineProps<{
    activo: boolean;
}>();
</script>

<template>
    <Badge
        variant="outline"
        :class="
            activo
                ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300'
                : 'border-red-200 bg-red-50 text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300'
        "
    >
        {{ activo ? 'Activo' : 'Inactivo' }}
    </Badge>
</template>
