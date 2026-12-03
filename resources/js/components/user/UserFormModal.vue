<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Check, Loader2, Sparkles, User as UserIcon } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Role, User } from '@/types/models/user';

const props = defineProps<{
    open: boolean;
    user?: User | null;
    roles: Role[];
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const form = useForm({
    role_id: '' as string | number,
    name: '',
    num_doc: '',
    telefono: '',
    email: '',
    password: '',
    is_active: true,
});

// ── Consulta Online DNI (RENIEC) ─────────────────────────────────────────────
const consultandoDni = ref(false);
const errorDni = ref('');
const exitoDni = ref('');
let dniTimeout: ReturnType<typeof setTimeout>;
let initialDoc = '';

async function ejecutarConsultaDni(dniParam?: string) {
    const cleanVal = (dniParam || form.num_doc || '').trim();
    errorDni.value = '';
    exitoDni.value = '';

    if (cleanVal.length !== 8 || !/^\d+$/.test(cleanVal)) {
        if (cleanVal.length > 0 && cleanVal.length !== 8) {
            errorDni.value =
                'El DNI debe contener exactamente 8 dígitos numéricos.';
        }
        return;
    }

    consultandoDni.value = true;
    try {
        const resp = await fetch(`/api/dni/${cleanVal}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        });
        const data = await resp.json();

        if (!data.success || data.error) {
            errorDni.value =
                data.error ||
                'No se encontraron datos para el DNI especificado.';
            return;
        }

        const nombreEncontrado =
            data.nombre_completo ||
            [data.nombres, data.apellido_paterno, data.apellido_materno]
                .filter(Boolean)
                .join(' ');

        if (nombreEncontrado) {
            form.name = nombreEncontrado;
            exitoDni.value = 'Nombres obtenidos de RENIEC';
        }
    } catch {
        errorDni.value = 'Error de conexión al consultar el DNI.';
    } finally {
        consultandoDni.value = false;
    }
}

watch(
    () => form.num_doc,
    (val) => {
        clearTimeout(dniTimeout);
        errorDni.value = '';
        exitoDni.value = '';
        const cleanVal = (val || '').trim();

        // Solo consultar automáticamente si es nuevo valor de 8 dígitos y difiere del inicial
        if (
            cleanVal.length === 8 &&
            /^\d+$/.test(cleanVal) &&
            cleanVal !== initialDoc
        ) {
            dniTimeout = setTimeout(() => {
                ejecutarConsultaDni(cleanVal);
            }, 300);
        }
    },
);

watch(
    () => props.open,
    (isOpen) => {
        errorDni.value = '';
        exitoDni.value = '';
        if (isOpen && props.user) {
            initialDoc = props.user.num_doc ?? '';
            form.role_id = props.user.role_id ?? '';
            form.name = props.user.name;
            form.num_doc = props.user.num_doc ?? '';
            form.telefono = props.user.telefono ?? '';
            form.email = props.user.email;
            form.password = '';
            form.is_active = props.user.is_active;
        } else if (isOpen) {
            initialDoc = '';
            form.reset();
            form.clearErrors();
            form.role_id = props.roles[0]?.id ?? '';
            form.is_active = true;
        }
    },
);

function submit() {
    const data = {
        ...form.data(),
        role_id: Number(form.role_id),
    };

    if (props.user) {
        form.transform(() => data).put(`/users/${props.user.id}`, {
            onSuccess: () => emit('update:open', false),
            preserveScroll: true,
        });
    } else {
        form.transform(() => data).post('/users', {
            onSuccess: () => emit('update:open', false),
            preserveScroll: true,
        });
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-3xl">
            <form @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle
                        class="flex items-center gap-2 text-lg font-bold"
                    >
                        <UserIcon class="size-5 text-foreground" />
                        <span>{{
                            user ? 'Editar Usuario' : 'Nuevo Usuario'
                        }}</span>
                    </DialogTitle>
                    <DialogDescription class="text-xs text-muted-foreground">
                        {{
                            user
                                ? 'Actualiza los datos del usuario, permisos y credenciales.'
                                : 'Registra un nuevo usuario en el sistema. Al ingresar el DNI se autocompletarán los nombres.'
                        }}
                    </DialogDescription>
                </DialogHeader>

                <div
                    class="grid grid-cols-1 items-start gap-4 py-4 sm:grid-cols-2"
                >
                    <!-- DNI / Documento -->
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between">
                            <Label for="num_doc" class="text-xs font-semibold"
                                >DNI (8 dígitos)</Label
                            >
                            <span
                                v-if="consultandoDni"
                                class="flex items-center gap-1 text-[11px] font-medium text-primary"
                            >
                                <Loader2 class="size-3.5 animate-spin" />
                                <span>Consultando...</span>
                            </span>
                        </div>
                        <div class="relative">
                            <Input
                                id="num_doc"
                                v-model="form.num_doc"
                                placeholder="Ej. 12345678"
                                maxlength="8"
                                class="rounded-xs pr-8 font-mono text-xs"
                                :disabled="form.processing"
                                @keydown.enter.prevent="ejecutarConsultaDni()"
                            />
                            <span
                                v-if="consultandoDni"
                                class="absolute top-1/2 right-2.5 -translate-y-1/2 text-primary"
                            >
                                <Loader2 class="size-4 animate-spin" />
                            </span>
                        </div>
                        <InputError :message="form.errors.num_doc" />
                        <p
                            v-if="errorDni"
                            class="mt-0.5 text-[11px] font-medium text-destructive"
                        >
                            {{ errorDni }}
                        </p>
                        <p
                            v-if="exitoDni"
                            class="mt-0.5 flex items-center gap-1 text-[11px] font-medium text-emerald-600 dark:text-emerald-400"
                        >
                            <Sparkles class="size-3" />
                            <span>{{ exitoDni }}</span>
                        </p>
                    </div>

                    <!-- Nombre Completo -->
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between">
                            <Label for="name" class="text-xs font-semibold">
                                Nombre Completo
                                <span class="text-rose-500">*</span>
                            </Label>
                            <span
                                v-if="exitoDni"
                                class="text-[10px] text-muted-foreground"
                            >
                                Obtenido de RENIEC (editable)
                            </span>
                        </div>
                        <Input
                            id="name"
                            v-model="form.name"
                            placeholder="Ej. Juan Carlos Pérez Rojas"
                            class="rounded-xs text-xs"
                            required
                            :disabled="form.processing"
                        />
                        <InputError :message="form.errors.name" />
                    </div>

                    <!-- Celular (WhatsApp) -->
                    <div class="space-y-1.5">
                        <Label for="telefono" class="text-xs font-semibold">
                            Celular (WhatsApp)
                        </Label>
                        <Input
                            id="telefono"
                            v-model="form.telefono"
                            type="tel"
                            inputmode="tel"
                            placeholder="Ej. 987654321"
                            maxlength="20"
                            class="rounded-xs font-mono text-xs"
                            :disabled="form.processing"
                        />
                        <InputError :message="form.errors.telefono" />
                        <p class="text-[11px] text-muted-foreground">
                            Para emitir por WhatsApp. Si es de otro país,
                            incluye su código.
                        </p>
                    </div>

                    <!-- Correo Electrónico -->
                    <div class="space-y-1.5">
                        <Label for="email" class="text-xs font-semibold">
                            Correo Electrónico
                            <span class="text-rose-500">*</span>
                        </Label>
                        <Input
                            id="email"
                            type="email"
                            v-model="form.email"
                            placeholder="usuario@empresa.com"
                            class="rounded-xs text-xs"
                            required
                            :disabled="form.processing"
                        />
                        <InputError :message="form.errors.email" />
                    </div>

                    <!-- Rol -->
                    <div class="space-y-1.5">
                        <Label for="role_id" class="text-xs font-semibold">
                            Rol del Usuario
                            <span class="text-rose-500">*</span>
                        </Label>
                        <select
                            id="role_id"
                            v-model="form.role_id"
                            class="h-9.5 w-full rounded-xs border border-input bg-background px-3 py-2 text-xs text-foreground shadow-2xs transition-all focus:ring-2 focus:ring-primary focus:outline-none"
                            required
                            :disabled="form.processing"
                        >
                            <option
                                v-for="r in roles"
                                :key="r.id"
                                :value="r.id"
                            >
                                {{ r.name }}
                            </option>
                        </select>
                        <InputError :message="form.errors.role_id" />
                    </div>

                    <!-- Contraseña -->
                    <div class="space-y-1.5">
                        <Label for="password" class="text-xs font-semibold">
                            Contraseña
                            {{
                                user
                                    ? '(Opcional, dejar en blanco para no cambiar)'
                                    : '*'
                            }}
                        </Label>
                        <Input
                            id="password"
                            type="password"
                            v-model="form.password"
                            placeholder="••••••••••••"
                            class="rounded-xs text-xs"
                            :required="!user"
                            :disabled="form.processing"
                        />
                        <InputError :message="form.errors.password" />
                    </div>

                    <!-- Estado Activo -->
                    <div class="self-end pb-2">
                        <label
                            class="flex cursor-pointer items-center gap-2.5 text-xs font-semibold text-foreground"
                        >
                            <input
                                type="checkbox"
                                v-model="form.is_active"
                                class="size-4 rounded text-primary focus:ring-primary"
                                :disabled="form.processing"
                            />
                            <span>Usuario Activo en el Sistema</span>
                        </label>
                    </div>
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="form.processing"
                        class="rounded-xs text-xs"
                        @click="emit('update:open', false)"
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        :disabled="form.processing || consultandoDni"
                        class="cursor-pointer gap-1.5 rounded-xs bg-primary text-xs text-primary-foreground hover:bg-primary/90"
                    >
                        <Loader2
                            v-if="form.processing"
                            class="size-4 animate-spin"
                        />
                        <Check v-else class="size-4" />
                        <span>{{
                            user ? 'Guardar Cambios' : 'Crear Usuario'
                        }}</span>
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
