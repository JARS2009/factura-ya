<script setup lang="ts">
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { hoy, sumarMeses } from '@/lib/vencimiento';

const props = defineProps<{
    errors: Partial<
        Record<'expires_at' | 'max_users' | 'max_companies', string>
    >;
    /** Vencimiento ya guardado: si sigue vigente, los atajos suman a partir de él. */
    vencimientoActual?: string | null;
    /** Al crear no se permite una fecha pasada. */
    minimo?: string;
    /** Registros que el cliente ya tiene, para compararlos con el límite. */
    usuarios?: number;
    empresas?: number;
    /** Los tres campos en una sola fila (modales anchos). */
    enFila?: boolean;
}>();

const expiresAt = defineModel<string>('expiresAt', { required: true });
const maxUsers = defineModel<number | string>('maxUsers', { required: true });
const maxCompanies = defineModel<number | string>('maxCompanies', {
    required: true,
});

const atajos = [
    { meses: 1, texto: '1 mes' },
    { meses: 2, texto: '2 meses' },
    { meses: 3, texto: '3 meses' },
    { meses: 6, texto: '6 meses' },
    { meses: 12, texto: '1 año' },
];

const base = computed(() =>
    props.vencimientoActual && props.vencimientoActual >= hoy()
        ? props.vencimientoActual
        : hoy(),
);
</script>

<template>
    <div
        class="grid gap-4"
        :class="
            enFila ? 'grid-cols-1 sm:grid-cols-[2fr_1fr_1fr]' : 'grid-cols-2'
        "
    >
        <div
            class="space-y-1.5"
            :class="enFila ? 'sm:col-span-1' : 'col-span-2'"
        >
            <Label for="expires_at" class="gap-1 text-xs font-semibold">
                Fecha de Vencimiento
                <span class="text-destructive">*</span>
            </Label>
            <Input
                id="expires_at"
                v-model="expiresAt"
                type="date"
                :min="minimo"
                required
            />
            <div class="flex flex-wrap gap-1.5">
                <button
                    v-for="atajo in atajos"
                    :key="atajo.meses"
                    type="button"
                    class="cursor-pointer rounded-xs border px-2 py-0.5 text-[11px] font-semibold transition-colors"
                    :class="
                        expiresAt === sumarMeses(base, atajo.meses)
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'border-border text-muted-foreground hover:bg-muted hover:text-foreground'
                    "
                    @click="expiresAt = sumarMeses(base, atajo.meses)"
                >
                    {{ atajo.texto }}
                </button>
            </div>
            <p class="text-[11px] text-muted-foreground">
                {{
                    base === hoy()
                        ? 'Los atajos cuentan desde hoy.'
                        : 'Los atajos suman desde el vencimiento actual.'
                }}
                Ese día todavía tiene acceso.
            </p>
            <InputError :message="errors.expires_at" />
        </div>

        <div class="space-y-1.5">
            <Label for="max_users" class="gap-1 text-xs font-semibold">
                Límite de Usuarios
                <span class="text-destructive">*</span>
            </Label>
            <Input
                id="max_users"
                v-model="maxUsers"
                type="number"
                min="1"
                max="10000"
                step="1"
                required
            />
            <p class="text-[11px] text-muted-foreground">
                {{
                    usuarios === undefined
                        ? 'Incluye al administrador.'
                        : `Ahora tiene ${usuarios}.`
                }}
            </p>
            <InputError :message="errors.max_users" />
        </div>

        <div class="space-y-1.5">
            <Label for="max_companies" class="gap-1 text-xs font-semibold">
                Límite de Empresas
                <span class="text-destructive">*</span>
            </Label>
            <Input
                id="max_companies"
                v-model="maxCompanies"
                type="number"
                min="1"
                max="10000"
                step="1"
                required
            />
            <p
                v-if="empresas !== undefined"
                class="text-[11px] text-muted-foreground"
            >
                Ahora tiene {{ empresas }}.
            </p>
            <InputError :message="errors.max_companies" />
        </div>
    </div>
</template>
