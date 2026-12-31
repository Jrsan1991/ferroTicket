<script setup lang="ts">
import { Form, Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { ArrowLeft, Save } from '@lucide/vue';
import { computed, ref, watchEffect } from 'vue';
import {
    edit,
    index,
    show,
    update,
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
import { Checkbox } from '@/components/ui/checkbox';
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
import type { BreadcrumbItem, RolResumen, UsuarioDetalle } from '@/types';

type Props = {
    usuario: UsuarioDetalle;
    roles: RolResumen[];
    puedeCambiarRol: boolean;
};

const props = defineProps<Props>();

// Actualiza dinámicamente las migas de pan con el usuario que se está editando.
watchEffect(() => {
    setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
        breadcrumbs: [
            {
                title: 'Usuarios',
                href: index(),
            },
            {
                title: props.usuario.name,
                href: show(props.usuario.id_usuario),
            },
            {
                title: 'Editar',
                href: edit(props.usuario.id_usuario),
            },
        ],
    });
});

const idRolSeleccionado = ref<string>(String(props.usuario.id_rol));
const generoSeleccionado = ref<string>(
    props.usuario.genero || 'SIN_ESPECIFICAR',
);
const cambiarPassword = ref(false);

// Convierte la fecha ISO recibida del backend al formato YYYY-MM-DD requerido por <input type="date">.
const fechaNacimientoInicial = computed(() =>
    props.usuario.fecha_nacimiento
        ? props.usuario.fecha_nacimiento.slice(0, 10)
        : '',
);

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
        <Head :title="`Editar ${usuario.name}`" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                :title="`Editar a ${usuario.name}`"
                description="Actualiza los datos de identidad, rol asignado, contacto o contraseña del usuario."
            />

            <Button variant="outline" size="sm" as-child>
                <Link :href="show(usuario.id_usuario)">
                    <ArrowLeft class="size-4" />
                    <span>Volver a la ficha</span>
                </Link>
            </Button>
        </div>

        <Form
            v-bind="update.form.patch(usuario.id_usuario)"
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
                        Datos principales del usuario y nivel de autorización
                    </CardDescription>
                </CardHeader>
                <CardContent class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="nombre">Nombre *</Label>
                        <Input
                            id="nombre"
                            name="nombre"
                            :default-value="usuario.nombre"
                            required
                            maxlength="60"
                            @change="validate('nombre')"
                        />
                        <InputError :message="errors.nombre" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="apellido">Apellido *</Label>
                        <Input
                            id="apellido"
                            name="apellido"
                            :default-value="usuario.apellido"
                            required
                            maxlength="60"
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
                            :default-value="usuario.identificacion"
                            required
                            maxlength="10"
                            @change="validate('identificacion')"
                        />
                        <InputError :message="errors.identificacion" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="id_rol">Rol asignado *</Label>
                        <template v-if="puedeCambiarRol">
                            <input
                                type="hidden"
                                name="id_rol"
                                :value="idRolSeleccionado"
                            />
                            <Select v-model="idRolSeleccionado">
                                <SelectTrigger id="id_rol">
                                    <SelectValue
                                        placeholder="Selecciona un rol"
                                    />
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
                        </template>
                        <template v-else>
                            <Input
                                id="id_rol"
                                :model-value="usuario.rol?.nombre"
                                disabled
                            />
                            <p class="text-xs text-muted-foreground">
                                Solo un administrador puede cambiar el rol.
                            </p>
                        </template>
                    </div>
                </CardContent>
            </Card>

            <!-- Sección 2: Cuenta y contraseña opcional -->
            <Card>
                <CardHeader>
                    <CardTitle class="text-base"
                        >Cuenta y credenciales</CardTitle
                    >
                    <CardDescription>
                        Identificadores de inicio de sesión y restablecimiento
                        opcional de contraseña
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-5">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="username">Nombre de usuario *</Label>
                            <Input
                                id="username"
                                name="username"
                                :default-value="usuario.username"
                                required
                                maxlength="60"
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
                                :default-value="usuario.email"
                                required
                                maxlength="255"
                                @change="validate('email')"
                            />
                            <InputError :message="errors.email" />
                        </div>
                    </div>

                    <div class="rounded-lg border bg-muted/20 p-4">
                        <div class="flex items-center gap-2.5">
                            <Checkbox
                                id="cambiar_password"
                                :model-value="cambiarPassword"
                                @update:model-value="
                                    (valor) =>
                                        (cambiarPassword = valor === true)
                                "
                            />
                            <Label
                                for="cambiar_password"
                                class="cursor-pointer text-sm font-medium"
                            >
                                Establecer una nueva contraseña para este
                                usuario
                            </Label>
                        </div>

                        <div
                            v-if="cambiarPassword"
                            class="mt-4 grid gap-4 sm:grid-cols-2"
                        >
                            <div class="grid gap-2">
                                <Label for="password">Nueva contraseña *</Label>
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    required
                                    autocomplete="new-password"
                                    placeholder="Mínimo 8 caracteres"
                                    @change="
                                        (evento: Event) =>
                                            validarContrasena(
                                                evento,
                                                touch,
                                                validate,
                                            )
                                    "
                                />
                                <InputError :message="errors.password" />
                            </div>

                            <div class="grid gap-2">
                                <Label for="password_confirmation"
                                    >Confirmar nueva contraseña *</Label
                                >
                                <PasswordInput
                                    id="password_confirmation"
                                    name="password_confirmation"
                                    required
                                    autocomplete="new-password"
                                    placeholder="Repite la nueva contraseña"
                                    @change="
                                        (evento: Event) =>
                                            validarContrasena(
                                                evento,
                                                touch,
                                                validate,
                                            )
                                    "
                                />
                                <InputError
                                    :message="errors.password_confirmation"
                                />
                            </div>
                        </div>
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
                        Información de contacto y residencia
                    </CardDescription>
                </CardHeader>
                <CardContent class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="telefono">Teléfono</Label>
                        <Input
                            id="telefono"
                            name="telefono"
                            :default-value="usuario.telefono ?? ''"
                            maxlength="20"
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
                            :default-value="fechaNacimientoInicial"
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
                            :default-value="usuario.ciudad ?? ''"
                            maxlength="60"
                            @change="validate('ciudad')"
                        />
                        <InputError :message="errors.ciudad" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="pais">País</Label>
                        <Input
                            id="pais"
                            name="pais"
                            :default-value="usuario.pais ?? ''"
                            maxlength="60"
                            @change="validate('pais')"
                        />
                        <InputError :message="errors.pais" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="direccion">Dirección</Label>
                        <Input
                            id="direccion"
                            name="direccion"
                            :default-value="usuario.direccion ?? ''"
                            maxlength="100"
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
                    <Link :href="show(usuario.id_usuario)">Cancelar</Link>
                </Button>

                <Button
                    type="submit"
                    :disabled="processing"
                    data-test="actualizar-usuario-button"
                >
                    <Save class="size-4" />
                    <span>{{
                        processing ? 'Guardando...' : 'Guardar cambios'
                    }}</span>
                </Button>
            </div>
        </Form>
    </div>
</template>
