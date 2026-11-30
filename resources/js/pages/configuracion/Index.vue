<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ChevronRight, CreditCard, Package, Users } from '@lucide/vue';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Configuración', href: '/configuracion' },
        ],
    },
});

defineProps<{
    conteos: { metodosPago: number; productos: number; clientes: number };
}>();

const secciones = [
    {
        clave: 'metodosPago',
        titulo: 'Métodos de Pago',
        detalle: 'Efectivo, tarjetas, billeteras y transferencias.',
        href: '/configuracion/metodos-pago',
        icono: CreditCard,
    },
    {
        clave: 'productos',
        titulo: 'Catálogo de Productos',
        detalle: 'Productos y servicios que vendes, con precio e IGV.',
        href: '/configuracion/productos',
        icono: Package,
    },
    {
        clave: 'clientes',
        titulo: 'Clientes',
        detalle: 'Datos para emitir boletas y facturas.',
        href: '/configuracion/clientes',
        icono: Users,
    },
] as const;
</script>

<template>
    <div class="flex flex-1 flex-col gap-4 p-2.5 sm:p-3.5 lg:p-4">
        <Head title="Configuración" />

        <h1 class="text-xl font-extrabold text-foreground">Configuración</h1>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <Link
                v-for="seccion in secciones"
                :key="seccion.clave"
                :href="seccion.href"
                class="group flex items-start gap-3 rounded-xs border border-border bg-card p-4 transition hover:border-primary/50 hover:shadow-md"
            >
                <span
                    class="flex size-10 shrink-0 items-center justify-center rounded-xs bg-primary/10 text-primary transition group-hover:bg-primary group-hover:text-primary-foreground"
                >
                    <component :is="seccion.icono" class="size-5" />
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-bold text-foreground">
                        {{ seccion.titulo }}
                        <span
                            class="ml-1 font-mono text-xs text-muted-foreground"
                            >{{ conteos[seccion.clave] }}</span
                        >
                    </span>
                    <span class="mt-1 block text-xs text-muted-foreground">
                        {{ seccion.detalle }}
                    </span>
                </span>
                <ChevronRight
                    class="size-4 text-muted-foreground transition group-hover:translate-x-0.5"
                />
            </Link>
        </div>
    </div>
</template>
