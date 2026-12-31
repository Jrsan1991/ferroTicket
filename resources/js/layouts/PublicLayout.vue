<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { TrainFront } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { Toaster } from '@/components/ui/sonner';
import { dashboard, home, login, register } from '@/routes';
import { index as catalogo } from '@/routes/catalogo';

const page = usePage();
const conSesion = computed(() => Boolean(page.props.auth?.user));
</script>

<template>
    <div class="flex min-h-screen flex-col bg-background text-foreground">
        <a
            href="#contenido"
            class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:rounded-md focus:bg-primary focus:px-4 focus:py-2 focus:text-primary-foreground"
        >
            Saltar al contenido
        </a>

        <header class="border-b">
            <div
                class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-3"
            >
                <Link
                    :href="home()"
                    class="flex items-center gap-2 font-semibold"
                >
                    <TrainFront class="size-5" aria-hidden="true" />
                    Tren de la Libertad
                </Link>
                <nav
                    aria-label="Principal"
                    class="flex flex-wrap items-center gap-2"
                >
                    <Button variant="ghost" size="sm" as-child>
                        <Link :href="home()">Viajes</Link>
                    </Button>
                    <Button variant="ghost" size="sm" as-child>
                        <Link :href="catalogo()">Turismo</Link>
                    </Button>
                    <Button v-if="conSesion" size="sm" as-child>
                        <Link :href="dashboard()">Mi cuenta</Link>
                    </Button>
                    <template v-else>
                        <Button variant="outline" size="sm" as-child>
                            <Link :href="login()">Iniciar sesión</Link>
                        </Button>
                        <Button size="sm" as-child>
                            <Link :href="register()">Crear cuenta</Link>
                        </Button>
                    </template>
                </nav>
            </div>
        </header>

        <main id="contenido" tabindex="-1" class="flex-1">
            <slot />
        </main>

        <footer class="border-t">
            <p
                class="mx-auto max-w-6xl px-4 py-6 text-sm text-muted-foreground"
            >
                Tren de la Libertad · Los horarios se muestran en la hora de
                Ecuador.
            </p>
        </footer>

        <Toaster />
    </div>
</template>
