<script setup lang="ts">
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const props = defineProps<{
    errors: Partial<Record<'document_plan' | 'max_documents', string>>;
    /** Total ya guardado: las recargas suman a partir de él. */
    totalActual?: number | null;
    /** Comprobantes que el cliente ya gastó (solo al editar). */
    usados?: number;
}>();

const plan = defineModel<'unlimited' | 'limited'>('plan', { required: true });
const maximo = defineModel<number | string>('maximo', { required: true });

const opciones = [
    { valor: 'limited', texto: 'Por cantidad' },
    { valor: 'unlimited', texto: 'Ilimitado' },
] as const;

const paquetes = [100, 500, 1000];

/** Al crear, el paquete es el total; al editar, se suma a lo que ya tenía. */
const base = computed(() =>
    props.usados === undefined
        ? 0
        : Math.max(props.totalActual ?? props.usados, props.usados),
);

const disponibles = computed(() =>
    Math.max(Number(maximo.value || 0) - (props.usados ?? 0), 0),
);
</script>

<template>
    <div class="space-y-1.5">
        <Label for="max_documents" class="gap-1 text-xs font-semibold">
            Comprobantes (boletas y facturas)
            <span class="text-destructive">*</span>
        </Label>

        <div class="flex flex-wrap items-center gap-2">
            <div
                class="inline-flex rounded-xs border border-border p-0.5"
                role="group"
                aria-label="Tipo de plan de comprobantes"
            >
                <button
                    v-for="opcion in opciones"
                    :key="opcion.valor"
                    type="button"
                    class="cursor-pointer rounded-xs px-3 py-1 text-xs font-semibold transition-colors"
                    :class="
                        plan === opcion.valor
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    :aria-pressed="plan === opcion.valor"
                    @click="plan = opcion.valor"
                >
                    {{ opcion.texto }}
                </button>
            </div>

            <template v-if="plan === 'limited'">
                <Input
                    id="max_documents"
                    v-model="maximo"
                    type="number"
                    min="1"
                    step="1"
                    class="w-32"
                    placeholder="Total"
                    required
                />
                <button
                    v-for="paquete in paquetes"
                    :key="paquete"
                    type="button"
                    class="cursor-pointer rounded-xs border border-border px-2 py-0.5 text-[11px] font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                    @click="maximo = base + paquete"
                >
                    {{ usados === undefined ? paquete : `+${paquete}` }}
                </button>
            </template>
        </div>

        <p class="text-[11px] text-muted-foreground">
            <template v-if="usados !== undefined">
                Usados: {{ usados }}.
                <template v-if="plan === 'limited'">
                    Disponibles: {{ disponibles }}.
                </template>
            </template>
            <template v-if="plan === 'limited'">
                Es el total contratado: se gasta hasta agotarse y las notas de
                venta no descuentan.
            </template>
            <template v-else>Sin límite de emisión.</template>
        </p>

        <InputError :message="errors.document_plan || errors.max_documents" />
    </div>
</template>
