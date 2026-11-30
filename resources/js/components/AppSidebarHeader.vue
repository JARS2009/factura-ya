<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { CalendarClock, ReceiptText } from '@lucide/vue';
import { computed } from 'vue';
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

const page = usePage();
const isCentral = computed(() => Boolean(page.props.isCentral));
const plan = computed(() => page.props.plan ?? null);

const comprobantesBadge = computed(() => {
    const p = plan.value;
    if (!p) {
        return null;
    }

    if (p.comprobantes_maximo === null || p.comprobantes_restantes === null) {
        return {
            texto: 'Comprobantes ilimitados',
            tooltip: `Plan ilimitado · Emitidos: ${p.comprobantes_usados}`,
            clase: 'border-slate-200 bg-slate-50 text-slate-700 dark:border-slate-700 dark:bg-zinc-800/80 dark:text-slate-200',
            iconoClase: 'text-emerald-600 dark:text-emerald-400',
        };
    }

    const restantes = p.comprobantes_restantes;
    const maximo = p.comprobantes_maximo;
    const umbralAlerta = Math.max(5, Math.floor(maximo * 0.15));

    let clase =
        'border-slate-200 bg-slate-50 text-slate-700 dark:border-slate-700 dark:bg-zinc-800/80 dark:text-slate-200';
    let iconoClase = 'text-sky-600 dark:text-sky-400';

    if (restantes === 0) {
        clase =
            'border-red-300 bg-red-50 text-red-700 dark:border-red-800 dark:bg-red-950/40 dark:text-red-400';
        iconoClase = 'text-red-600 dark:text-red-400';
    } else if (restantes <= umbralAlerta) {
        clase =
            'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300';
        iconoClase = 'text-amber-600 dark:text-amber-400';
    }

    return {
        texto: `${restantes} ${restantes === 1 ? 'comprobante restante' : 'comprobantes restantes'}`,
        tooltip: `Usados: ${p.comprobantes_usados} de ${maximo} comprobantes contratados`,
        clase,
        iconoClase,
    };
});

const pagoBadge = computed(() => {
    const p = plan.value;
    if (!p) {
        return null;
    }

    if (p.dias_restantes === null || !p.expires_at) {
        return {
            texto: 'Sin vencimiento',
            tooltip: 'Tu plan no tiene fecha de vencimiento configurada',
            clase: 'border-slate-200 bg-slate-50 text-slate-600 dark:border-slate-700 dark:bg-zinc-800/80 dark:text-slate-300',
            iconoClase: 'text-slate-500 dark:text-slate-400',
        };
    }

    const dias = p.dias_restantes;
    const [anio, mes, dia] = p.expires_at.split('-');
    const fechaLegible = `${dia}/${mes}/${anio}`;

    let texto: string;
    let clase =
        'border-slate-200 bg-slate-50 text-slate-700 dark:border-slate-700 dark:bg-zinc-800/80 dark:text-slate-200';
    let iconoClase = 'text-indigo-600 dark:text-indigo-400';

    if (dias < 0) {
        texto = 'Pago vencido';
        clase =
            'border-red-300 bg-red-50 text-red-700 dark:border-red-800 dark:bg-red-950/40 dark:text-red-400';
        iconoClase = 'text-red-600 dark:text-red-400';
    } else if (dias === 0) {
        texto = 'Vence hoy';
        clase =
            'border-red-300 bg-red-50 text-red-700 dark:border-red-800 dark:bg-red-950/40 dark:text-red-400';
        iconoClase = 'text-red-600 dark:text-red-400';
    } else if (dias === 1) {
        texto = '1 día para tu próximo pago';
        clase =
            'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300';
        iconoClase = 'text-amber-600 dark:text-amber-400';
    } else {
        texto = `${dias} días para tu próximo pago`;
        if (dias <= 5) {
            clase =
                'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300';
            iconoClase = 'text-amber-600 dark:text-amber-400';
        }
    }

    return {
        texto,
        tooltip: `Fecha límite de pago: ${fechaLegible}`,
        clase,
        iconoClase,
    };
});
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

        <!-- Estado del plan (comprobantes restantes y próximo pago) + acciones -->
        <div class="relative z-10 flex shrink-0 items-center gap-2">
            <template v-if="!isCentral && plan">
                <div
                    v-if="comprobantesBadge"
                    :title="comprobantesBadge.tooltip"
                    :class="comprobantesBadge.clase"
                    class="inline-flex items-center gap-1.5 rounded-xs border px-2.5 py-1 text-xs font-semibold shadow-2xs"
                >
                    <ReceiptText
                        class="size-3.5 shrink-0"
                        :class="comprobantesBadge.iconoClase"
                    />
                    <span class="whitespace-nowrap">{{
                        comprobantesBadge.texto
                    }}</span>
                </div>

                <div
                    v-if="pagoBadge"
                    :title="pagoBadge.tooltip"
                    :class="pagoBadge.clase"
                    class="hidden items-center gap-1.5 rounded-xs border px-2.5 py-1 text-xs font-semibold shadow-2xs sm:inline-flex"
                >
                    <CalendarClock
                        class="size-3.5 shrink-0"
                        :class="pagoBadge.iconoClase"
                    />
                    <span class="whitespace-nowrap">{{ pagoBadge.texto }}</span>
                </div>
            </template>

            <slot name="actions" />
        </div>
    </header>
</template>
