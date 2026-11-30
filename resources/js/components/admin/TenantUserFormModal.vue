<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Check, Loader2, Sparkles, User as UserIcon } from '@lucide/vue';
import { ref, watch } from 'vue';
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
import type { TenantRole, TenantUsuario } from '@/types/models/tenant';

const props = defineProps<{
    open: boolean;
    tenantId: string;
    user?: TenantUsuario | null;
    roles: TenantRole[];
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const form = useForm({
    role_id: '' as string | number,
    name: '',
    num_doc: '',
    email: '',
    password: '',
    is_active: true,
});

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
        const resp = await fetch(`/admin/api/dni/${cleanVal}`, {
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
        form.clearErrors();

        if (isOpen && props.user) {
            initialDoc = props.user.num_doc ?? '';
            form.role_id = props.user.role_id ?? props.roles[0]?.id ?? '';
            form.name = props.user.name;
            form.num_doc = props.user.num_doc ?? '';
            form.email = props.user.email;
            form.password = '';
            form.is_active = props.user.is_active;
        } else if (isOpen) {
            initialDoc = '';
            form.reset();
            form.role_id = props.roles[0]?.id ?? '';
            form.is_active = true;
        }
    },
);

function submit() {
    const payload = {
        ...form.data(),
        role_id: Number(form.role_id),
    };

    if (props.user) {
        form.transform(() => payload).put(
            `/admin/tenants/${props.tenantId}/users/${props.user.id}`,
            {
                preserveScroll: true,
                onSuccess: () => emit('update:open', false),
            },
        );
    } else {
        form.transform(() => payload).post(
            `/admin/tenants/${props.tenantId}/users`,
            {
                preserveScroll: true,
                onSuccess: () => emit('update:open', false),
            },
        );
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="rounded-xs sm:max-w-xl">
            <form @submit.prevent="submit" class="space-y-4">
                <DialogHeader>
                    <DialogTitle
                        class="flex items-center gap-2 text-lg font-bold"
                    >
                        <UserIcon class="size-5 text-primary" />
                        <span>{{
                            user ? 'Editar Usuario' : 'Nuevo Usuario'
                        }}</span>
                    </DialogTitle>
                    <DialogDescription class="text-xs">
                        {{
                            user
                                ? 'Actualiza los datos, rol o estado de acceso de esta cuenta.'
                                : 'Crea una nueva cuenta de acceso dentro de este cliente.'
                        }}
                    </DialogDescription>
                </DialogHeader>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <Label for="user-num-doc" class="text-xs font-semibold">
                            DNI
                        </Label>
                        <div class="flex gap-1.5">
                            <Input
                                id="user-num-doc"
                                v-model="form.num_doc"
                                type="text"
                                maxlength="20"
                                placeholder="8 dígitos"
                                class="h-9 rounded-xs font-mono text-sm"
                            />
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                class="size-9 shrink-0 rounded-xs"
                                :disabled="consultandoDni"
                                title="Consultar DNI en RENIEC"
                                @click="ejecutarConsultaDni()"
                            >
                                <Loader2
                                    v-if="consultandoDni"
                                    class="size-4 animate-spin"
                                />
                                <Sparkles v-else class="size-4 text-primary" />
                            </Button>
                        </div>
                        <p
                            v-if="exitoDni"
                            class="flex items-center gap-1 text-[11px] text-emerald-600 dark:text-emerald-400"
                        >
                            <Check class="size-3" />
                            <span>{{ exitoDni }}</span>
                        </p>
                        <p v-if="errorDni" class="text-[11px] text-destructive">
                            {{ errorDni }}
                        </p>
                        <InputError :message="form.errors.num_doc" />
                    </div>

                    <div class="space-y-1.5">
                        <Label for="user-role" class="text-xs font-semibold">
                            Rol <span class="text-destructive">*</span>
                        </Label>
                        <select
                            id="user-role"
                            v-model="form.role_id"
                            required
                            class="h-9 w-full rounded-xs border border-input bg-background px-3 text-sm text-foreground shadow-xs transition-colors focus:border-ring focus:ring-1 focus:ring-ring focus:outline-none"
                        >
                            <option
                                v-for="role in roles"
                                :key="role.id"
                                :value="role.id"
                            >
                                {{ role.name }}
                            </option>
                        </select>
                        <InputError :message="form.errors.role_id" />
                    </div>

                    <div class="space-y-1.5 sm:col-span-2">
                        <Label for="user-name" class="text-xs font-semibold">
                            Nombre Completo
                            <span class="text-destructive">*</span>
                        </Label>
                        <Input
                            id="user-name"
                            v-model="form.name"
                            type="text"
                            placeholder="Ej. JUAN PEREZ GOMEZ"
                            class="h-9 rounded-xs text-sm"
                            required
                        />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div class="space-y-1.5">
                        <Label for="user-email" class="text-xs font-semibold">
                            Correo Electrónico
                            <span class="text-destructive">*</span>
                        </Label>
                        <Input
                            id="user-email"
                            v-model="form.email"
                            type="email"
                            placeholder="usuario@empresa.com"
                            class="h-9 rounded-xs text-sm"
                            required
                        />
                        <InputError :message="form.errors.email" />
                    </div>

                    <div class="space-y-1.5">
                        <Label
                            for="user-password"
                            class="text-xs font-semibold"
                        >
                            Contraseña
                            <span v-if="!user" class="text-destructive">*</span>
                        </Label>
                        <Input
                            id="user-password"
                            v-model="form.password"
                            type="password"
                            :placeholder="
                                user
                                    ? 'Dejar vacío para mantener'
                                    : 'Mínimo 8 caracteres'
                            "
                            class="h-9 rounded-xs text-sm"
                            :required="!user"
                        />
                        <InputError :message="form.errors.password" />
                    </div>
                </div>

                <div class="pt-1">
                    <label
                        class="inline-flex cursor-pointer items-center gap-2 select-none"
                    >
                        <input
                            v-model="form.is_active"
                            type="checkbox"
                            class="size-4 rounded border-border text-primary focus:ring-primary"
                        />
                        <span class="text-sm font-medium text-foreground">
                            Usuario activo (puede iniciar sesión)
                        </span>
                    </label>
                </div>

                <DialogFooter class="gap-2 pt-2">
                    <Button
                        type="button"
                        variant="outline"
                        class="rounded-xs"
                        :disabled="form.processing"
                        @click="emit('update:open', false)"
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        class="gap-2 rounded-xs"
                        :disabled="form.processing"
                    >
                        <Loader2
                            v-if="form.processing"
                            class="size-4 animate-spin"
                        />
                        <span>{{
                            user ? 'Guardar Cambios' : 'Crear Usuario'
                        }}</span>
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
