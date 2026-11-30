<script setup lang="ts">
import { ArrowRight } from '@lucide/vue';
import { Spinner } from '@/components/ui/spinner';

/*
 * Tarjeta de una empresa o sucursal. Toda la superficie ingresa: el botón se
 * estira sobre ella y las acciones quedan por encima.
 */
defineProps<{
    nombre: string;
    vista: 'grid' | 'list';
    cargando?: boolean;
    deshabilitada?: boolean;
}>();

defineEmits<{ ingresar: [] }>();
</script>

<template>
    <article
        class="group relative flex gap-4 rounded-md border bg-card text-card-foreground shadow-xs transition-all duration-200 hover:border-primary/50 hover:shadow-md has-[[data-ingresar]:focus-visible]:border-primary has-[[data-ingresar]:focus-visible]:ring-[3px] has-[[data-ingresar]:focus-visible]:ring-ring/40"
        :class="
            vista === 'grid'
                ? 'min-h-56 flex-col p-5 motion-safe:hover:-translate-y-0.5'
                : 'flex-col p-4 sm:flex-row sm:items-center'
        "
    >
        <div
            class="flex items-start justify-between gap-3"
            :class="{ 'sm:order-first': vista === 'list' }"
        >
            <slot name="icono" />
            <div v-if="vista === 'grid'" class="relative z-10">
                <slot name="insignia" />
            </div>
        </div>

        <div class="flex min-w-0 flex-1 flex-col gap-2">
            <div class="flex flex-wrap items-center gap-2">
                <h3 class="line-clamp-2 leading-snug font-semibold">
                    {{ nombre }}
                </h3>
                <slot v-if="vista === 'list'" name="insignia" />
            </div>
            <slot />
        </div>

        <div
            class="flex items-center gap-2"
            :class="vista === 'grid' ? 'border-t pt-4' : 'justify-end'"
        >
            <button
                type="button"
                data-ingresar
                class="inline-flex h-9.5 cursor-pointer items-center justify-center gap-2 rounded-md bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors outline-none after:absolute after:inset-0 after:rounded-md hover:bg-primary/90 disabled:cursor-wait disabled:opacity-60"
                :class="{ 'flex-1': vista === 'grid' }"
                :disabled="deshabilitada"
                :aria-label="`Ingresar a ${nombre}`"
                @click="$emit('ingresar')"
            >
                <Spinner v-if="cargando" />
                {{ cargando ? 'Ingresando…' : 'Ingresar' }}
                <ArrowRight
                    v-if="!cargando"
                    class="size-4 transition-transform group-hover:translate-x-0.5"
                />
            </button>

            <div v-if="$slots.acciones" class="relative z-10">
                <slot name="acciones" />
            </div>
        </div>
    </article>
</template>
