<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Building2,
    LayoutGrid,
    ReceiptText,
    RefreshCw,
    Settings,
    Store,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import NavFacturacion from '@/components/NavFacturacion.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useRol } from '@/composables/useRol';
import type { NavItem } from '@/types';

const page = usePage();
const { esSuperAdmin, esAdministrador } = useRol();

const isCentral = computed(() => Boolean(page.props.isCentral));

const currentTenant = computed(() => page.props.currentTenant ?? null);

const contexto = computed(() => page.props.contexto ?? null);

// Panel central (administrador de la plataforma)
const centralNavItems: NavItem[] = [
    { title: 'Clientes', href: '/admin/tenants', icon: Building2 },
];

// Navegación principal del tenant
const platformNavItems: NavItem[] = [
    { title: 'Dashboard', href: '/dashboard', icon: LayoutGrid },
];

// Administración del tenant. Las restricciones reales se validan en el servidor.
const adminNavItems = computed<NavItem[]>(() => {
    const items: NavItem[] = [];

    if (esSuperAdmin.value || esAdministrador.value) {
        // Se administra la empresa del contexto; para cambiarla está el botón «Sede».
        const empresaId = contexto.value?.empresa_id;

        items.push({
            title: 'Empresa',
            href: empresaId ? `/empresas/${empresaId}` : '/empresas',
            activeUrl: '/empresas',
            icon: Building2,
        });
        items.push({
            title: 'Configuración',
            href: '/configuracion',
            activeUrl: '/configuracion',
            icon: Settings,
        });
    }

    if (esSuperAdmin.value) {
        items.push({ title: 'Usuarios', href: '/users', icon: Users });
    }

    return items;
});

const homeUrl = computed(() =>
    isCentral.value ? '/admin/tenants' : '/dashboard',
);
</script>

<template>
    <Sidebar
        collapsible="icon"
        variant="sidebar"
        class="border-r border-sidebar-border bg-sidebar select-none"
    >
        <!-- Encabezado del Sidebar / Marca / Cliente -->
        <SidebarHeader
            :class="[
                'border-b border-sidebar-border group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0',
                !isCentral && contexto?.empresa_logo_url
                    ? 'p-0'
                    : 'px-3 py-3.5',
            ]"
        >
            <SidebarMenu>
                <SidebarMenuItem
                    v-if="!isCentral && contexto?.empresa_logo_url"
                >
                    <!-- Con logo de empresa: solo se muestra el logo (sin texto) -->
                    <Link
                        :href="homeUrl"
                        class="block w-full overflow-hidden py-2 group-data-[collapsible=icon]:h-10"
                    >
                        <img
                            :src="contexto.empresa_logo_url"
                            :alt="contexto.empresa_nombre ?? 'Logo'"
                            class="mx-auto block h-auto w-[39%] object-contain group-data-[collapsible=icon]:h-full group-data-[collapsible=icon]:w-auto"
                        />
                    </Link>
                </SidebarMenuItem>
                <SidebarMenuItem v-else>
                    <SidebarMenuButton
                        size="lg"
                        as-child
                        class="h-11 rounded-lg transition-colors group-data-[collapsible=icon]:mx-auto group-data-[collapsible=icon]:size-10 group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:p-0 hover:bg-slate-100 dark:hover:bg-slate-800"
                    >
                        <Link
                            :href="homeUrl"
                            class="flex w-full items-center gap-3 group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:gap-0"
                        >
                            <div
                                class="flex aspect-square size-9 shrink-0 items-center justify-center rounded-lg bg-primary text-primary-foreground shadow-xs group-data-[collapsible=icon]:mx-auto"
                            >
                                <Building2 v-if="isCentral" class="size-5" />
                                <ReceiptText v-else class="size-5" />
                            </div>
                            <div
                                class="grid flex-1 text-left text-sm leading-tight transition-opacity duration-200 group-data-[collapsible=icon]:hidden"
                            >
                                <span
                                    class="truncate font-bold tracking-tight text-slate-900 dark:text-slate-100"
                                >
                                    {{
                                        isCentral
                                            ? 'Sistema de Gestión'
                                            : currentTenant?.name ||
                                              'Mi Negocio'
                                    }}
                                </span>
                                <span
                                    class="truncate text-[11px] font-medium text-slate-500 dark:text-slate-400"
                                >
                                    <template v-if="isCentral"
                                        >Panel Central</template
                                    >
                                    <template v-else>
                                        {{
                                            contexto?.sucursal_nombre ||
                                            currentTenant?.subdomain ||
                                            'Local'
                                        }}
                                    </template>
                                </span>
                            </div>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <!-- Contenido de Navegación con Espaciado Generoso entre Secciones -->
        <SidebarContent class="space-y-6 py-4">
            <!-- Central Navigation -->
            <template v-if="isCentral">
                <NavMain
                    :items="centralNavItems"
                    title="Administración Global"
                />
            </template>

            <!-- Tenant Navigation -->
            <template v-else>
                <NavMain :items="platformNavItems" title="Principal">
                    <NavFacturacion />
                </NavMain>
                <NavMain
                    v-if="adminNavItems.length > 0"
                    :items="adminNavItems"
                    title="Administración"
                />
            </template>
        </SidebarContent>

        <!-- Pie del Sidebar: Contexto Activo Simplificado y Perfil de Usuario -->
        <SidebarFooter class="space-y-2.5 border-t border-sidebar-border p-2.5">
            <!-- Tarjeta Minimalista de Contexto Activo (sin cajas anidadas) -->
            <div
                v-if="contexto && !isCentral"
                class="space-y-1.5 rounded-lg border border-slate-200/80 bg-slate-50/90 p-2.5 transition-all group-data-[collapsible=icon]:hidden dark:border-slate-800 dark:bg-slate-900/60"
            >
                <div class="flex items-center justify-between gap-1.5">
                    <div class="flex min-w-0 items-center gap-1.5">
                        <Store class="size-3.5 shrink-0 text-primary" />
                        <span
                            class="truncate text-xs font-semibold text-slate-800 dark:text-slate-200"
                        >
                            {{ contexto.sucursal_nombre || 'Sede Principal' }}
                        </span>
                    </div>
                    <div
                        class="inline-flex shrink-0 items-center gap-1"
                        title="Estado en línea"
                    >
                        <span class="relative flex size-2">
                            <span
                                class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"
                            ></span>
                            <span
                                class="relative inline-flex size-2 rounded-full bg-emerald-500"
                            ></span>
                        </span>
                        <span
                            class="text-[10px] font-medium text-emerald-600 dark:text-emerald-400"
                            >En línea</span
                        >
                    </div>
                </div>

                <div
                    class="flex items-center justify-between border-t border-slate-200/60 pt-0.5 text-[11px] text-slate-500 dark:border-slate-800/60 dark:text-slate-400"
                >
                    <span
                        class="max-w-[120px] truncate"
                        :title="contexto.empresa_nombre ?? undefined"
                    >
                        {{ contexto.empresa_nombre }}
                    </span>
                    <Link
                        href="/context/cambiar"
                        method="post"
                        as="button"
                        class="inline-flex shrink-0 cursor-pointer items-center gap-1 text-[11px] font-semibold text-primary transition-colors hover:text-primary/80 hover:underline"
                        title="Cambiar de empresa o sucursal"
                    >
                        <RefreshCw class="size-2.5" />
                        <span>Sede</span>
                    </Link>
                </div>
            </div>

            <!-- Perfil de Usuario Integrado -->
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
