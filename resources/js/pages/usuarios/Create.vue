<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, UserPlus } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    create,
    index,
    store,
} from '@/actions/App/Http/Controllers/UsuarioController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { validarContrasena } from '@/lib/validacion';
import type { RolResumen } from '@/types';

type Props = {
    roles: RolResumen[];
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Usuarios',
                href: index(),
            },
            {
                title: 'Nuevo usuario',
                href: create(),
            },
        ],
    },
});

// Propone el rol sin privilegios; cualquier otro debe elegirse de forma explícita.
const idRolSeleccionado = ref<string>(
    String(props.roles.find((rol) => rol.tipo_rol === 'Turista')?.id_rol ?? ''),
);
const generoSeleccionado = ref<string>('SIN_ESPECIFICAR');

// Calcula la fecha máxima permitida (ayer) para cumplir la regla before:today.
const fechaMaximaNacimiento = computed(() => {
    const ayer = new Date();
    ayer.setDate(ayer.getDate() - 1);

    return ayer.toISOString().slice(0, 10);
});
</script>

<template>
    <div
        class="mx-auto flex h-full w-full max-w-4xl flex-1 flex-col gap-6 rounded-xl p-4 md:p-6"
    >
        <Head title="Nuevo usuario" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                title="Registrar nuevo usuario"
                description="Completa los datos de identidad, rol asignado y credenciales de acceso."
            />

            <Button variant="outline" size="sm" as-child>
                <Link :href="index()">
                    <ArrowLeft class="size-4" />
                    <span>Volver al listado</span>
                </Link>
            </Button>
        </div>

        <Form
            v-bind="store.form()"
            :validation-timeout="500"
            class="space-y-6"
            v-slot="{ errors, processing, touch, validate, validating }"
        >
            <!-- Sección 1: Identidad y rol -->
            <Card>
                <CardHeader>
                    <CardTitle class="text-base"
                        >Identidad y rol del sistema</CardTitle
                    >
                    <CardDescription>
                        Información básica obligatoria y nivel de permisos
                    </CardDescription>
                </CardHeader>
                <CardContent class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="nombre">Nombre *</Label>
                        <Input
                            id="nombre"
                            name="nombre"
                            required
                            maxlength="60"
                            placeholder="Ej. Ana"
                            autocomplete="given-name"
                            @change="validate('nombre')"
                        />
                        <InputError :message="errors.nombre" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="apellido">Apellido *</Label>
                        <Input
                            id="apellido"
                            name="apellido"
                            required
                            maxlength="60"
                            placeholder="Ej. Pérez"
                            autocomplete="family-name"
                            @change="validate('apellido')"
                        />
                        <InputError :message="errors.apellido" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="identificacion"
                            >Cédula / Identificación *</Label
                        >
                        <Input
                            id="identificacion"
                            name="identificacion"
                            required
                            maxlength="10"
                            placeholder="Máximo 10 caracteres"
                            @change="validate('identificacion')"
                        />
                        <InputError :message="errors.identificacion" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="id_rol">Rol asignado *</Label>
                        <input
                            type="hidden"
                            name="id_rol"
                            :value="idRolSeleccionado"
                        />
                        <Select v-model="idRolSeleccionado">
                            <SelectTrigger id="id_rol">
                                <SelectValue placeholder="Selecciona un rol" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="rol in roles"
                                    :key="rol.id_rol"
                                    :value="String(rol.id_rol)"
                                >
                                    {{ rol.nombre }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="errors.id_rol" />
                    </div>
                </CardContent>
            </Card>

            <!-- Sección 2: Credenciales de acceso -->
            <Card>
                <CardHeader>
                    <CardTitle class="text-base"
                        >Credenciales de acceso</CardTitle
                    >
                    <CardDescription>
                        Correo electrónico, nombre de usuario y contraseña
                        inicial
                    </CardDescription>
                </CardHeader>
                <CardContent class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="username">Nombre de usuario *</Label>
                        <Input
                            id="username"
                            name="username"
                            required
                            maxlength="60"
                            placeholder="Ej. ana_perez"
                            autocomplete="off"
                            @change="validate('username')"
                        />
                        <InputError :message="errors.username" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="email">Correo electrónico *</Label>
                        <Input
                            id="email"
                            name="email"
                            type="email"
                            required
                            maxlength="255"
                            placeholder="ana@ejemplo.com"
                            autocomplete="off"
                            @change="validate('email')"
                        />
                        <InputError :message="errors.email" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="password">Contraseña *</Label>
                        <PasswordInput
                            id="password"
                            name="password"
                            required
                            autocomplete="new-password"
                            placeholder="Mínimo 8 caracteres"
                            @change="
                                (evento: Event) =>
                                    validarContrasena(evento, touch, validate)
                            "
                        />
                        <InputError :message="errors.password" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="password_confirmation"
                            >Confirmar contraseña *</Label
                        >
                        <PasswordInput
                            id="password_confirmation"
                            name="password_confirmation"
                            required
                            autocomplete="new-password"
                            placeholder="Repite la contraseña"
                            @change="
                                (evento: Event) =>
                                    validarContrasena(evento, touch, validate)
                            "
                        />
                        <InputError :message="errors.password_confirmation" />
                    </div>
                </CardContent>
            </Card>

            <!-- Sección 3: Datos personales opcionales -->
            <Card>
                <CardHeader>
                    <CardTitle class="text-base"
                        >Datos personales (opcionales)</CardTitle
                    >
                    <CardDescription>
                        Información complementaria de contacto y ubicación
                    </CardDescription>
                </CardHeader>
                <CardContent class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="telefono">Teléfono</Label>
                        <Input
                            id="telefono"
                            name="telefono"
                            maxlength="20"
                            placeholder="Ej. 0991234567"
                            @change="validate('telefono')"
                        />
                        <InputError :message="errors.telefono" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="fecha_nacimiento"
                            >Fecha de nacimiento</Label
                        >
                        <Input
                            id="fecha_nacimiento"
                            name="fecha_nacimiento"
                            type="date"
                            :max="fechaMaximaNacimiento"
                            @change="validate('fecha_nacimiento')"
                        />
                        <InputError :message="errors.fecha_nacimiento" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="genero">Género</Label>
                        <input
                            type="hidden"
                            name="genero"
                            :value="
                                generoSeleccionado === 'SIN_ESPECIFICAR'
                                    ? ''
                                    : generoSeleccionado
                            "
                        />
                        <Select v-model="generoSeleccionado">
                            <SelectTrigger id="genero">
                                <SelectValue placeholder="Sin especificar" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="SIN_ESPECIFICAR"
                                    >Sin especificar</SelectItem
                                >
                                <SelectItem value="Femenino"
                                    >Femenino</SelectItem
                                >
                                <SelectItem value="Masculino"
                                    >Masculino</SelectItem
                                >
                                <SelectItem value="Otro">Otro</SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="errors.genero" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="ciudad">Ciudad</Label>
                        <Input
                            id="ciudad"
                            name="ciudad"
                            maxlength="60"
                            placeholder="Ej. Quito"
                            @change="validate('ciudad')"
                        />
                        <InputError :message="errors.ciudad" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="pais">País</Label>
                        <Input
                            id="pais"
                            name="pais"
                            maxlength="60"
                            placeholder="Ej. Ecuador"
                            @change="validate('pais')"
                        />
                        <InputError :message="errors.pais" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="direccion">Dirección</Label>
                        <Input
                            id="direccion"
                            name="direccion"
                            maxlength="100"
                            placeholder="Calle principal y número"
                            @change="validate('direccion')"
                        />
                        <InputError :message="errors.direccion" />
                    </div>
                </CardContent>
            </Card>

            <div class="flex items-center justify-end gap-3">
                <p
                    v-if="validating"
                    class="mr-auto text-xs text-muted-foreground"
                    role="status"
                >
                    Validando…
                </p>

                <Button type="button" variant="outline" as-child>
                    <Link :href="index()">Cancelar</Link>
                </Button>

                <Button
                    type="submit"
                    :disabled="processing"
                    data-test="guardar-usuario-button"
                >
                    <UserPlus class="size-4" />
                    <span>{{
                        processing ? 'Guardando...' : 'Crear usuario'
                    }}</span>
                </Button>
            </div>
        </Form>
    </div>
</template>
