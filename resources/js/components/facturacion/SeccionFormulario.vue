<script setup lang="ts">
import type { Component } from 'vue';

/** Tarjeta con encabezado para un bloque de un formulario largo. */
defineProps<{
    titulo: string;
    icono: Component;
}>();
</script>

<template>
    <!-- Sin overflow-hidden: las listas de sugerencias salen de la tarjeta. -->
    <section class="rounded-xs border border-border/80 bg-card shadow-xs">
        <header
            class="flex items-center gap-2 border-b border-border/60 px-3 py-2"
        >
            <span
                class="flex size-6 items-center justify-center rounded-xs bg-primary/10 text-primary"
            >
                <component :is="icono" class="size-3.5" />
            </span>
            <h2 class="text-sm font-bold">{{ titulo }}</h2>
        </header>
        <div class="space-y-3 p-3">
            <slot />
        </div>
    </section>
</template>
