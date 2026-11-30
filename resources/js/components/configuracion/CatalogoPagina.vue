<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, Plus, Search } from '@lucide/vue';
import { onBeforeUnmount, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

const props = defineProps<{
    titulo: string;
    descripcion: string;
    nuevoTexto: string;
    url: string;
    search?: string;
    placeholder: string;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
}>();

defineEmits<{ nuevo: [] }>();

const busqueda = ref(props.search ?? '');
let temporizador: ReturnType<typeof setTimeout> | undefined;

watch(busqueda, (valor) => {
    clearTimeout(temporizador);
    temporizador = setTimeout(() => {
        router.get(
            props.url,
            { search: valor || undefined },
            { preserveState: true, replace: true },
        );
    }, 300);
});

onBeforeUnmount(() => clearTimeout(temporizador));
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-4 p-2.5 sm:p-3.5 lg:p-4">
        <Head :title="titulo" />

        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <div class="flex items-center gap-3">
                <Link
                    href="/configuracion"
                    class="flex size-9 shrink-0 items-center justify-center rounded-xs border border-border text-muted-foreground transition hover:bg-muted hover:text-foreground"
                    title="Volver a Configuración"
                >
                    <ArrowLeft class="size-4" />
                </Link>
                <div>
                    <h1 class="text-xl font-extrabold text-foreground">
                        {{ titulo }}
                        <span
                            class="ml-1 font-mono text-sm text-muted-foreground"
                            >{{ total }}</span
                        >
                    </h1>
                    <p class="text-xs text-muted-foreground">
                        {{ descripcion }}
                    </p>
                </div>
            </div>
            <Button type="button" class="gap-1.5" @click="$emit('nuevo')">
                <Plus class="size-4" />
                {{ nuevoTexto }}
            </Button>
        </div>

        <div class="relative w-full max-w-sm">
            <Search
                class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <Input
                v-model="busqueda"
                type="search"
                :placeholder="placeholder"
                class="pl-9"
            />
        </div>

        <div
            class="overflow-x-auto rounded-xs border border-border/80 bg-card shadow-xs"
        >
            <table class="w-full text-left text-sm">
                <slot />
            </table>
            <p
                v-if="total === 0"
                class="px-4 py-8 text-center text-sm text-muted-foreground"
            >
                No hay registros.
            </p>
        </div>

        <div v-if="links.length > 3" class="flex flex-wrap justify-end gap-1">
            <Link
                v-for="link in links"
                :key="link.label"
                :href="link.url ?? ''"
                class="rounded-xs border px-3 py-1.5 text-xs font-semibold"
                :class="{
                    'border-primary bg-primary text-primary-foreground':
                        link.active,
                    'pointer-events-none opacity-40': !link.url,
                }"
                v-html="link.label"
            />
        </div>

        <slot name="modales" />
    </div>
</template>
