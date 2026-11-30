<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import PlaceholderPattern from '@/components/PlaceholderPattern.vue';
import { dashboard } from '@/routes';

defineProps<{
    comprobantes: { usados: number; maximo: number | null };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Dashboard" />

    <div
        class="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4"
    >
        <div class="grid auto-rows-min gap-4 md:grid-cols-3">
            <div
                class="flex aspect-video flex-col justify-center gap-1 rounded-xl border border-sidebar-border/70 p-5 dark:border-sidebar-border"
            >
                <p class="text-sm font-medium text-muted-foreground">
                    {{
                        comprobantes.maximo === null
                            ? 'Comprobantes emitidos'
                            : 'Comprobantes disponibles'
                    }}
                </p>
                <p class="text-3xl font-bold text-foreground">
                    {{
                        comprobantes.maximo === null
                            ? comprobantes.usados
                            : Math.max(
                                  comprobantes.maximo - comprobantes.usados,
                                  0,
                              )
                    }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{
                        comprobantes.maximo === null
                            ? 'Plan ilimitado.'
                            : `Usados ${comprobantes.usados} de ${comprobantes.maximo} boletas y facturas.`
                    }}
                </p>
            </div>
            <div
                class="relative aspect-video overflow-hidden rounded-xl border border-sidebar-border/70 dark:border-sidebar-border"
            >
                <PlaceholderPattern />
            </div>
            <div
                class="relative aspect-video overflow-hidden rounded-xl border border-sidebar-border/70 dark:border-sidebar-border"
            >
                <PlaceholderPattern />
            </div>
        </div>
        <div
            class="relative min-h-[100vh] flex-1 rounded-xl border border-sidebar-border/70 md:min-h-min dark:border-sidebar-border"
        >
            <PlaceholderPattern />
        </div>
    </div>
</template>
