<script setup lang="ts">
// Los mismos datos de un gráfico en forma de tabla, para quien no pueda o no quiera leerlo dibujado.
defineProps<{
    columnas: string[];
    filas: (string | number)[][];
}>();
</script>

<template>
    <details v-if="filas.length > 0" class="mt-3 text-sm">
        <summary
            class="cursor-pointer text-xs text-muted-foreground hover:text-foreground"
        >
            Ver como tabla
        </summary>
        <div class="mt-2 max-h-64 overflow-auto">
            <table class="w-full text-left text-xs">
                <thead class="border-b text-muted-foreground">
                    <tr>
                        <th
                            v-for="(columna, indice) in columnas"
                            :key="columna"
                            class="py-1.5 pr-3 font-medium"
                            :class="indice === 0 ? '' : 'text-right'"
                        >
                            {{ columna }}
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-for="(fila, posicion) in filas" :key="posicion">
                        <td
                            v-for="(celda, indice) in fila"
                            :key="indice"
                            class="py-1.5 pr-3"
                            :class="
                                indice === 0 ? '' : 'text-right tabular-nums'
                            "
                        >
                            {{ celda }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </details>
</template>
