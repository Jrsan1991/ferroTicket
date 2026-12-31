<script setup lang="ts">
import { formatearMoneda } from '@/lib/vigencia';
import type { Importes } from '@/types';

defineProps<{
    importes: Importes;
}>();
</script>

<template>
    <dl class="space-y-1 text-sm">
        <div class="flex justify-between">
            <dt class="text-muted-foreground">Subtotal</dt>
            <dd>{{ formatearMoneda(importes.subtotal) }}</dd>
        </div>
        <div class="flex justify-between">
            <dt class="text-muted-foreground">Descuentos</dt>
            <dd>
                <template v-if="Number(importes.total_descuento) > 0"
                    >−</template
                >{{ formatearMoneda(importes.total_descuento) }}
            </dd>
        </div>
        <div class="flex justify-between">
            <dt class="text-muted-foreground">
                IVA ({{ Number(importes.porcentaje_impuesto) }} %)
            </dt>
            <dd>{{ formatearMoneda(importes.monto_impuesto) }}</dd>
        </div>
        <div class="flex justify-between border-t pt-2 text-base font-semibold">
            <dt>Total</dt>
            <dd data-test="total-orden">
                {{ formatearMoneda(importes.monto_total) }}
            </dd>
        </div>
    </dl>
</template>
