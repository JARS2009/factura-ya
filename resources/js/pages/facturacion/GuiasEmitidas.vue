<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { FilePlus2, FileText, RefreshCw } from '@lucide/vue';
import { ref } from 'vue';
import MenuAcciones from '@/components/shared/MenuAcciones.vue';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { estadosGuia } from '@/lib/facturacion';
import type { PaginatedData } from '@/types';
import type { GuiaResumen } from '@/types/models/guia';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: '/dashboard' },
            { title: 'Guías', href: '/facturacion/guias/emitidas' },
        ],
    },
});

defineProps<{ guias: PaginatedData<GuiaResumen> }>();

const reintentando = ref(false);

function reintentar(guia: GuiaResumen): void {
    if (!guia.reintentar_url || reintentando.value) {
        return;
    }

    reintentando.value = true;
    router.post(
        guia.reintentar_url,
        {},
        {
            preserveScroll: true,
            onFinish: () => (reintentando.value = false),
        },
    );
}
</script>

<template>
    <div class="flex flex-1 flex-col gap-4 p-3 sm:p-4 lg:p-5">
        <Head title="Guías de remisión" />

        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h1
                    class="text-xl font-extrabold tracking-tight text-foreground sm:text-2xl"
                >
                    Guías de remisión
                </h1>
                <p class="text-xs text-muted-foreground">
                    Consulta las guías emitidas, descarga PDF / XML / CDR y
                    reenvía las pendientes.
                </p>
            </div>
            <Button
                as-child
                size="sm"
                class="h-8 gap-1.5 rounded-xs text-xs font-semibold"
            >
                <Link href="/facturacion/guias">
                    <FilePlus2 class="size-3.5" />
                    <span>Emitir</span>
                </Link>
            </Button>
        </div>

        <div
            class="overflow-x-auto rounded-xs border border-border/80 bg-card shadow-xs"
        >
            <table class="w-full text-left text-sm">
                <thead
                    class="bg-muted/40 text-xs text-muted-foreground uppercase"
                >
                    <tr>
                        <th class="px-4 py-3">Guía</th>
                        <th class="px-4 py-3">Destinatario</th>
                        <th class="px-4 py-3">Motivo</th>
                        <th class="px-4 py-3">Estado</th>
                        <th class="px-4 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border/60">
                    <tr v-for="guia in guias.data" :key="guia.id">
                        <td class="px-4 py-2.5">
                            <span class="font-mono font-semibold">{{
                                guia.numero
                            }}</span>
                            <span class="block text-xs text-muted-foreground">{{
                                guia.fecha
                            }}</span>
                        </td>
                        <td class="px-4 py-2.5 text-xs">
                            {{ guia.destinatario }}
                        </td>
                        <td class="px-4 py-2.5 text-xs">{{ guia.motivo }}</td>
                        <td class="px-4 py-2.5 text-xs">
                            <span
                                class="font-semibold"
                                :class="estadosGuia[guia.estado].clase"
                                >{{ estadosGuia[guia.estado].texto }}</span
                            >
                            <span
                                class="block max-w-xs truncate text-muted-foreground"
                                :title="guia.mensaje ?? undefined"
                                >{{ guia.mensaje }}</span
                            >
                        </td>
                        <td class="px-4 py-2.5 text-right">
                            <MenuAcciones :nombre="guia.numero">
                                <DropdownMenuItem as-child>
                                    <a
                                        :href="guia.pdf_url"
                                        target="_blank"
                                        rel="noopener"
                                    >
                                        <FileText class="size-4" /> Ver PDF
                                    </a>
                                </DropdownMenuItem>
                                <DropdownMenuItem v-if="guia.xml_url" as-child>
                                    <a :href="guia.xml_url" download>
                                        <FileText class="size-4" /> XML
                                    </a>
                                </DropdownMenuItem>
                                <DropdownMenuItem v-if="guia.cdr_url" as-child>
                                    <a :href="guia.cdr_url" download>
                                        <FileText class="size-4" /> CDR
                                    </a>
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    v-if="guia.reintentar_url"
                                    :disabled="reintentando"
                                    @select="reintentar(guia)"
                                >
                                    <RefreshCw class="size-4" /> Consultar o
                                    reenviar
                                </DropdownMenuItem>
                            </MenuAcciones>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p
                v-if="!guias.data.length"
                class="px-4 py-8 text-center text-sm text-muted-foreground"
            >
                Todavía no hay guías en esta sucursal.
            </p>
        </div>

        <div
            v-if="guias.last_page > 1"
            class="flex items-center justify-between pt-1"
        >
            <span class="text-xs font-medium text-muted-foreground">
                Página {{ guias.current_page }} de
                {{ guias.last_page }} &middot; {{ guias.total }} registros
            </span>
            <div class="flex items-center gap-1">
                <template v-for="link in guias.links" :key="link.label">
                    <Link
                        v-if="link.url"
                        :href="link.url"
                        preserve-scroll
                        class="rounded-xs px-2.5 py-1 text-xs font-bold transition-colors"
                        :class="
                            link.active
                                ? 'bg-primary text-primary-foreground shadow-xs'
                                : 'bg-muted text-muted-foreground hover:text-foreground'
                        "
                    >
                        <span v-html="link.label" />
                    </Link>
                    <span
                        v-else
                        class="px-2 py-1 text-xs text-muted-foreground/50"
                        v-html="link.label"
                    />
                </template>
            </div>
        </div>
    </div>
</template>
