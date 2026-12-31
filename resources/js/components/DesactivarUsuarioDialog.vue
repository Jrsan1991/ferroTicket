<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { destroy } from '@/actions/App/Http/Controllers/UsuarioController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { UsuarioDetalle } from '@/types';

defineProps<{
    usuario: UsuarioDetalle | null;
}>();

const abierto = defineModel<boolean>('open', { required: true });
</script>

<template>
    <Dialog v-model:open="abierto">
        <DialogContent>
            <Form
                v-if="usuario"
                v-bind="destroy.form(usuario.id_usuario)"
                :options="{ preserveScroll: true }"
                class="space-y-6"
                @success="abierto = false"
                v-slot="{ errors, processing }"
            >
                <DialogHeader class="space-y-3">
                    <DialogTitle>¿Desactivar a {{ usuario.name }}?</DialogTitle>
                    <DialogDescription>
                        La cuenta
                        <span class="font-mono text-foreground">{{
                            usuario.email
                        }}</span>
                        ya no podrá iniciar sesión. Sus datos, reservas e
                        historial se conservan.
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-2">
                    <Label for="motivo">Motivo de la baja *</Label>
                    <Input
                        id="motivo"
                        name="motivo"
                        required
                        maxlength="255"
                        placeholder="Ej. Fin de contrato"
                    />
                    <InputError :message="errors.motivo" />
                </div>

                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary">
                            Cancelar
                        </Button>
                    </DialogClose>

                    <Button
                        type="submit"
                        variant="destructive"
                        :disabled="processing"
                        data-test="confirmar-desactivar-usuario"
                    >
                        {{
                            processing ? 'Desactivando...' : 'Desactivar cuenta'
                        }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
