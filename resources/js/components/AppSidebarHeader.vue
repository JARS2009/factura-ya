<script setup lang="ts">
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);
</script>

<template>
    <header
        class="sticky top-0 z-20 flex h-13 shrink-0 items-center justify-between gap-3 border-b border-slate-200 bg-white/95 px-4 backdrop-blur-xs transition-[width,height] ease-linear sm:px-6 dark:border-slate-800 dark:bg-zinc-900/95"
    >
        <div class="flex min-w-0 items-center gap-3">
            <SidebarTrigger
                class="-ml-1 text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-zinc-800"
            />
            <template v-if="breadcrumbs && breadcrumbs.length > 0">
                <Breadcrumbs :breadcrumbs="breadcrumbs" />
            </template>
        </div>
        <!-- Accesos rápidos del módulo de facturación -->
        <div class="relative z-10 flex shrink-0 items-center gap-2">
            <slot name="actions" />
        </div>
    </header>
</template>
