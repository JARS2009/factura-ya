<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Building2, ShieldCheck } from '@lucide/vue';
import { computed } from 'vue';
import EmisionAnimada from '@/components/auth/EmisionAnimada.vue';
import LogoFactuNext from '@/components/shared/LogoFactuNext.vue';
import MarcaFactuNext from '@/components/shared/MarcaFactuNext.vue';

defineProps<{
    title?: string;
    description?: string;
}>();

const page = usePage<{
    empresaAcceso?: { nombre: string; logo_url: string } | null;
}>();
const negocio = computed(() => page.props.currentTenant?.name);
// Solo la vista de inicio de sesión envía el logo de la primera empresa.
const logoEmpresa = computed(() => page.props.empresaAcceso ?? null);
const anio = new Date().getFullYear();
</script>

<template>
    <div class="grid min-h-svh bg-background lg:grid-cols-2">
        <div class="flex flex-col gap-8 p-6 md:p-10">
            <header>
                <MarcaFactuNext class="text-[2.75rem]" />
            </header>

            <main class="flex flex-1 items-center justify-center">
                <div
                    class="flex w-full max-w-sm flex-col gap-8 motion-safe:animate-in motion-safe:duration-500 motion-safe:fade-in motion-safe:slide-in-from-bottom-3"
                >
                    <div class="flex flex-col gap-2">
                        <img
                            v-if="logoEmpresa"
                            :src="logoEmpresa.logo_url"
                            :alt="logoEmpresa.nombre"
                            class="mb-3 h-20 w-auto max-w-56 self-start object-contain object-left"
                        />
                        <p
                            v-else-if="negocio"
                            class="mb-1 inline-flex max-w-full items-center gap-1.5 self-start rounded-full border bg-card px-3 py-1 text-xs font-medium"
                        >
                            <Building2 class="size-3.5 shrink-0 text-primary" />
                            <span class="truncate">{{ negocio }}</span>
                        </p>
                        <h1
                            v-if="title"
                            class="text-2xl font-semibold tracking-tight text-balance md:text-3xl"
                        >
                            {{ title }}
                        </h1>
                        <p
                            v-if="description"
                            class="text-sm text-pretty text-muted-foreground"
                        >
                            {{ description }}
                        </p>
                    </div>

                    <div><slot /></div>
                </div>
            </main>

            <footer
                class="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground"
            >
                <span>© {{ anio }} FactuNext</span>
                <span class="inline-flex items-center gap-1.5">
                    <ShieldCheck class="size-3.5" />
                    Facturación electrónica para SUNAT
                </span>
            </footer>
        </div>

        <aside
            class="relative hidden overflow-hidden bg-primary text-primary-foreground lg:block"
        >
            <div class="cuadricula absolute inset-0" />
            <div
                class="absolute -top-32 -right-24 size-96 rounded-full bg-primary-foreground/15 blur-3xl"
            />
            <div
                class="absolute -bottom-40 -left-24 size-[28rem] rounded-full bg-black/20 blur-3xl"
            />

            <div
                class="sticky top-0 flex h-svh flex-col items-center justify-center gap-6 p-10"
            >
                <div
                    class="relative flex max-w-md flex-col items-center gap-3 text-center"
                >
                    <div class="logo-claro text-[3.25rem]">
                        <LogoFactuNext />
                    </div>
                    <p
                        class="text-3xl font-semibold tracking-tight [@media(max-height:760px)]:hidden"
                    >
                        Emite en segundos.
                    </p>
                    <p
                        class="text-sm text-balance opacity-85 [@media(max-height:760px)]:hidden"
                    >
                        Boletas, facturas y notas de venta desde un solo lugar,
                        sin complicaciones.
                    </p>
                </div>

                <div class="relative flex w-full justify-center">
                    <EmisionAnimada />
                </div>
            </div>
        </aside>
    </div>
</template>

<style scoped>
/* Versión del logo sobre el fondo del color principal. */
.logo-claro {
    --logo-color: var(--primary-foreground);
    --logo-fondo: var(--primary);
    --logo-texto: var(--primary-foreground);
    --logo-oscuro: color-mix(
        in srgb,
        var(--primary-foreground) 78%,
        var(--primary)
    );
}

.cuadricula {
    background-image:
        linear-gradient(currentColor 1px, transparent 1px),
        linear-gradient(90deg, currentColor 1px, transparent 1px);
    background-size: 40px 40px;
    opacity: 0.07;
    mask-image: radial-gradient(ellipse at center, #000 20%, transparent 75%);
}
</style>
