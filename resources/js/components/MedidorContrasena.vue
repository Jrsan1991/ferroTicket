<script setup lang="ts">
import { Check, Circle } from '@lucide/vue';
import { computed } from 'vue';

const props = defineProps<{
    password: string;
    // Reglas del servidor en formato passwordrules, p. ej. "minlength: 8; required: digit;".
    reglas: string;
}>();

// Lo que el servidor exigirá; sale de las mismas reglas con las que valida.
const requisitos = computed(() => {
    const minimo = Number(/minlength: (\d+)/.exec(props.reglas)?.[1] ?? 8);
    const exigencias: [string, string, RegExp][] = [
        ['required: upper', 'Una letra mayúscula', /\p{Lu}/u],
        ['required: lower', 'Una letra minúscula', /\p{Ll}/u],
        ['required: digit', 'Un número', /\d/],
        ['required: special', 'Un símbolo', /[^\p{L}\p{N}]/u],
    ];

    return [
        {
            texto: `Al menos ${minimo} caracteres`,
            cumple: props.password.length >= minimo,
        },
        ...exigencias
            .filter(([regla]) => props.reglas.includes(regla))
            .map(([, texto, patron]) => ({
                texto,
                cumple: patron.test(props.password),
            })),
    ];
});

const NIVELES = ['Muy débil', 'Débil', 'Aceptable', 'Buena', 'Fuerte'];
const COLORES = [
    'bg-red-500',
    'bg-red-500',
    'bg-amber-500',
    'bg-lime-500',
    'bg-emerald-600',
];

// Puntúa longitud y variedad; si falta algún requisito no pasa de "Débil".
const nivel = computed(() => {
    const clave = props.password;

    if (clave === '') {
        return 0;
    }

    const puntos = [
        clave.length >= 8,
        clave.length >= 12,
        /\p{Lu}/u.test(clave) && /\p{Ll}/u.test(clave),
        /\d/.test(clave),
        /[^\p{L}\p{N}]/u.test(clave),
    ].filter(Boolean).length;

    const total = Math.min(4, puntos);

    return requisitos.value.every((requisito) => requisito.cumple)
        ? Math.max(2, total)
        : Math.min(1, total);
});
</script>

<template>
    <div class="space-y-2" data-test="medidor-contrasena">
        <div
            role="meter"
            aria-label="Fortaleza de la contraseña"
            aria-valuemin="0"
            aria-valuemax="4"
            :aria-valuenow="nivel"
            :aria-valuetext="password ? NIVELES[nivel] : 'Sin contraseña'"
            class="grid grid-cols-4 gap-1"
        >
            <span
                v-for="paso in 4"
                :key="paso"
                class="h-1.5 rounded-full transition-colors"
                :class="
                    password && paso <= Math.max(nivel, 1)
                        ? COLORES[nivel]
                        : 'bg-muted'
                "
            />
        </div>

        <p v-if="password" class="text-xs font-medium" aria-live="polite">
            Fortaleza: {{ NIVELES[nivel] }}
        </p>

        <ul class="space-y-1 text-xs text-muted-foreground">
            <li
                v-for="requisito in requisitos"
                :key="requisito.texto"
                class="flex items-center gap-1.5"
                :class="{
                    'text-emerald-700 dark:text-emerald-400': requisito.cumple,
                }"
            >
                <Check v-if="requisito.cumple" class="size-3" />
                <Circle v-else class="size-3" />
                <span>{{ requisito.texto }}</span>
                <span class="sr-only">
                    {{ requisito.cumple ? '(cumplido)' : '(pendiente)' }}
                </span>
            </li>
        </ul>
    </div>
</template>
