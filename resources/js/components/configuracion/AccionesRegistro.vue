<script setup lang="ts">
import MenuAcciones from '@/components/shared/MenuAcciones.vue';
import {
    DropdownMenuItem,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { router } from '@inertiajs/vue3';
import { Pencil, Power, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import ConfirmDialog from '@/components/shared/ConfirmDialog.vue';

const props = defineProps<{
    /** URL del registro, p. ej. /configuracion/clientes/3 */
    url: string;
    nombre: string;
    activo: boolean;
}>();

defineEmits<{ editar: [] }>();

const confirmando = ref(false);
const eliminando = ref(false);

function alternar(): void {
    router.post(`${props.url}/toggle-activo`, {}, { preserveScroll: true });
}

function eliminar(): void {
    router.delete(props.url, {
        preserveScroll: true,
        onStart: () => (eliminando.value = true),
        onSuccess: () => (confirmando.value = false),
        onFinish: () => (eliminando.value = false),
    });
}
</script>

<template>
    <div class="flex justify-end gap-1">
        <MenuAcciones :nombre="nombre">
            <DropdownMenuItem @select="$emit('editar')">
                <Pencil />
                Editar
            </DropdownMenuItem>
            <DropdownMenuItem @select="alternar">
                <Power />
                {{ activo ? 'Desactivar' : 'Activar' }}
            </DropdownMenuItem>
            <DropdownMenuSeparator />
            <DropdownMenuItem
                variant="destructive"
                @select="confirmando = true"
            >
                <Trash2 />
                Eliminar
            </DropdownMenuItem>
        </MenuAcciones>

        <ConfirmDialog
            v-model:open="confirmando"
            title="Eliminar registro"
            :description="`¿Seguro que quieres eliminar «${nombre}»?`"
            confirm-label="Eliminar"
            :processing="eliminando"
            @confirm="eliminar"
        />
    </div>
</template>
