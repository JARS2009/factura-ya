<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ChevronRight,
    ClipboardList,
    FileDiff,
    FilePlus2,
    Files,
    ReceiptText,
    Truck,
} from '@lucide/vue';
import { computed } from 'vue';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';

const { isCurrentUrl } = useCurrentUrl();

const enFacturacion = computed(() =>
    ['comprobantes', 'emitir', 'notas', 'guias', 'guias/emitidas'].some(
        (pagina) => isCurrentUrl(`/facturacion/${pagina}`),
    ),
);

// Las entradas sin `href` todavía no tienen pantalla.
interface Opcion {
    texto: string;
    icono: typeof Files;
    href?: string;
}

const grupos: { titulo: string | null; opciones: Opcion[] }[] = [
    {
        titulo: null,
        opciones: [
            {
                texto: 'Comprobantes',
                icono: Files,
                href: '/facturacion/comprobantes',
            },
            {
                texto: 'Guías',
                icono: ClipboardList,
                href: '/facturacion/guias/emitidas',
            },
        ],
    },
    {
        titulo: 'Emitir',
        opciones: [
            {
                texto: 'Boleta o factura',
                icono: FilePlus2,
                href: '/facturacion/emitir',
            },
            {
                texto: 'Guía de remisión',
                icono: Truck,
                href: '/facturacion/guias',
            },
            {
                texto: 'Nota de crédito o débito',
                icono: FileDiff,
                href: '/facturacion/notas',
            },
        ],
    },
];
</script>

<template>
    <Collapsible
        as-child
        class="group/facturacion"
        :default-open="enFacturacion"
    >
        <SidebarMenuItem>
            <CollapsibleTrigger as-child>
                <SidebarMenuButton
                    tooltip="Facturación"
                    :is-active="enFacturacion"
                    :class="[
                        'flex w-full cursor-pointer items-center gap-3 group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:gap-0 group-data-[state=open]/facturacion:font-semibold focus-visible:bg-sidebar-accent focus-visible:ring-0',
                        enFacturacion &&
                            'bg-sidebar-accent/60 font-semibold text-sidebar-accent-foreground shadow-xs',
                    ]"
                >
                    <ReceiptText
                        class="size-5 shrink-0 group-data-[collapsible=icon]:mx-auto"
                    />
                    <span class="truncate group-data-[collapsible=icon]:hidden"
                        >Facturación</span
                    >
                    <ChevronRight
                        class="ml-auto size-4 shrink-0 text-muted-foreground transition-transform group-data-[collapsible=icon]:hidden group-data-[state=open]/facturacion:rotate-90"
                    />
                </SidebarMenuButton>
            </CollapsibleTrigger>

            <CollapsibleContent>
                <!-- La línea guía cae bajo el centro del ícono de «Facturación» -->
                <SidebarMenuSub
                    class="mr-0 ml-[1.125rem] translate-x-0 gap-0.5 py-1 pr-0 pl-2.5"
                >
                    <template v-for="grupo in grupos" :key="grupo.titulo ?? ''">
                        <li
                            v-if="grupo.titulo"
                            class="px-2 pt-2 pb-0.5 text-[10px] font-bold tracking-wider text-muted-foreground uppercase"
                        >
                            {{ grupo.titulo }}
                        </li>
                        <SidebarMenuSubItem
                            v-for="opcion in grupo.opciones"
                            :key="opcion.texto"
                        >
                            <SidebarMenuSubButton
                                v-if="opcion.href"
                                as-child
                                :is-active="isCurrentUrl(opcion.href)"
                                class="h-8 w-full translate-x-0 cursor-pointer gap-2.5 text-[13px] focus-visible:ring-1 [&>svg]:text-muted-foreground hover:[&>svg]:text-sidebar-accent-foreground"
                            >
                                <Link :href="opcion.href">
                                    <component :is="opcion.icono" />
                                    <span>{{ opcion.texto }}</span>
                                </Link>
                            </SidebarMenuSubButton>
                            <SidebarMenuSubButton
                                v-else
                                as="button"
                                type="button"
                                class="h-8 w-full translate-x-0 cursor-pointer gap-2.5 text-left text-[13px] focus-visible:ring-1 [&>svg]:text-muted-foreground hover:[&>svg]:text-sidebar-accent-foreground"
                            >
                                <component :is="opcion.icono" />
                                <span>{{ opcion.texto }}</span>
                            </SidebarMenuSubButton>
                        </SidebarMenuSubItem>
                    </template>
                </SidebarMenuSub>
            </CollapsibleContent>
        </SidebarMenuItem>
    </Collapsible>
</template>
