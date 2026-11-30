<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

/** Botón «Acciones» con desplegable: el formato de todas las acciones sobre un registro. */
defineProps<{
    /** Nombre del registro, para lectores de pantalla. */
    nombre: string;
}>();
</script>

<template>
    <!-- No modal: así un ítem puede abrir un diálogo sin dejar la página bloqueada. -->
    <DropdownMenu :modal="false">
        <DropdownMenuTrigger as-child>
            <Button
                type="button"
                variant="outline"
                size="sm"
                class="cursor-pointer gap-1.5"
                :aria-label="`Acciones de ${nombre}`"
                @click.stop
            >
                Acciones
                <ChevronDown class="size-4" />
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="min-w-44">
            <slot />
        </DropdownMenuContent>
    </DropdownMenu>
</template>
