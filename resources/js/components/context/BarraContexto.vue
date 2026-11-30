<script setup lang="ts">
import { LayoutGrid, List, Plus, Search, X } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

defineProps<{
    placeholder: string;
    textoCrear: string;
    puedeCrear?: boolean;
}>();

defineEmits<{ crear: [] }>();

const busqueda = defineModel<string>('busqueda', { required: true });
const vista = defineModel<'grid' | 'list'>('vista', { required: true });

const vistas = [
    { valor: 'grid', etiqueta: 'Ver en cuadrícula', icono: LayoutGrid },
    { valor: 'list', etiqueta: 'Ver en lista', icono: List },
] as const;
</script>

<template>
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
        <div class="relative flex-1">
            <Search
                class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <Input
                v-model="busqueda"
                type="text"
                class="h-11 bg-card px-10"
                :placeholder="placeholder"
                :aria-label="placeholder"
                @keydown.esc="busqueda = ''"
            />
            <button
                v-if="busqueda"
                type="button"
                class="absolute top-1/2 right-2 flex size-7 -translate-y-1/2 cursor-pointer items-center justify-center rounded-md text-muted-foreground outline-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
                aria-label="Limpiar búsqueda"
                @click="busqueda = ''"
            >
                <X class="size-4" />
            </button>
        </div>

        <div class="flex items-center gap-2.5">
            <Button
                v-if="puedeCrear"
                type="button"
                size="lg"
                class="flex-1 sm:flex-none"
                @click="$emit('crear')"
            >
                <Plus />
                {{ textoCrear }}
            </Button>

            <div
                class="ml-auto flex h-11 items-center gap-1 rounded-md border bg-card p-1"
                role="group"
                aria-label="Tipo de vista"
            >
                <button
                    v-for="opcion in vistas"
                    :key="opcion.valor"
                    type="button"
                    class="flex size-8.5 cursor-pointer items-center justify-center rounded-md transition-colors outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    :class="
                        vista === opcion.valor
                            ? 'bg-primary/10 text-primary'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    :aria-label="opcion.etiqueta"
                    :aria-pressed="vista === opcion.valor"
                    :title="opcion.etiqueta"
                    @click="vista = opcion.valor"
                >
                    <component :is="opcion.icono" class="size-4" />
                </button>
            </div>
        </div>
    </div>
</template>
