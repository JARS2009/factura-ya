<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AccionesRegistro from '@/components/configuracion/AccionesRegistro.vue';
import CatalogoPagina from '@/components/configuracion/CatalogoPagina.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SearchSelect } from '@/components/ui/select';
import type { MetodoPago } from '@/types/models/catalogo';
import type { PaginatedResponse } from '@/types/models/user';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Configuración', href: '/configuracion' },
            { title: 'Métodos de Pago', href: '/configuracion/metodos-pago' },
        ],
    },
});

defineProps<{
    metodos: PaginatedResponse<MetodoPago>;
    filters: { search?: string };
}>();

const URL_BASE = '/configuracion/metodos-pago';

const tipos = [
    { value: 'efectivo', label: 'Efectivo' },
    { value: 'tarjeta', label: 'Tarjeta' },
    { value: 'billetera_digital', label: 'Billetera digital' },
    { value: 'transferencia', label: 'Transferencia bancaria' },
    { value: 'otro', label: 'Otro' },
];
const nombreTipo = (valor: string): string =>
    tipos.find((tipo) => tipo.value === valor)?.label ?? valor;

const abierto = ref(false);
const editando = ref<number | null>(null);
const form = useForm({
    nombre: '',
    tipo: 'efectivo',
    requiere_referencia: false,
    requiere_comprobante_electronico: false,
    is_active: true,
});

function abrir(metodo?: MetodoPago): void {
    editando.value = metodo?.id ?? null;
    form.clearErrors();
    form.nombre = metodo?.nombre ?? '';
    form.tipo = metodo?.tipo ?? 'efectivo';
    form.requiere_referencia = metodo?.requiere_referencia ?? false;
    form.requiere_comprobante_electronico =
        metodo?.requiere_comprobante_electronico ?? false;
    form.is_active = metodo?.is_active ?? true;
    abierto.value = true;
}

function guardar(): void {
    const opciones = {
        preserveScroll: true,
        onSuccess: () => (abierto.value = false),
    };

    if (editando.value) {
        form.put(`${URL_BASE}/${editando.value}`, opciones);
    } else {
        form.post(URL_BASE, opciones);
    }
}
</script>

<template>
    <CatalogoPagina
        titulo="Métodos de Pago"
        descripcion="Formas en que te pagan tus clientes."
        nuevo-texto="Nuevo Método"
        placeholder="Buscar método..."
        :url="URL_BASE"
        :search="filters.search"
        :total="metodos.total"
        :links="metodos.links"
        @nuevo="abrir()"
    >
        <thead class="bg-muted/40 text-xs text-muted-foreground uppercase">
            <tr>
                <th class="px-4 py-3">Nombre</th>
                <th class="px-4 py-3">Tipo</th>
                <th class="px-4 py-3">Reglas</th>
                <th class="px-4 py-3">Estado</th>
                <th class="px-4 py-3 text-right">Acciones</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-border/60">
            <tr v-for="metodo in metodos.data" :key="metodo.id">
                <td class="px-4 py-2.5 font-semibold">{{ metodo.nombre }}</td>
                <td class="px-4 py-2.5 text-xs">
                    {{ nombreTipo(metodo.tipo) }}
                </td>
                <td class="px-4 py-2.5 text-xs text-muted-foreground">
                    <div v-if="metodo.requiere_referencia">
                        Pide número de operación
                    </div>
                    <div v-if="metodo.requiere_comprobante_electronico">
                        Exige boleta o factura
                    </div>
                </td>
                <td class="px-4 py-2.5">
                    <Badge
                        :variant="metodo.is_active ? 'default' : 'secondary'"
                        >{{ metodo.is_active ? 'Activo' : 'Inactivo' }}</Badge
                    >
                </td>
                <td class="px-4 py-2.5">
                    <AccionesRegistro
                        :url="`${URL_BASE}/${metodo.id}`"
                        :nombre="metodo.nombre"
                        :activo="metodo.is_active"
                        @editar="abrir(metodo)"
                    />
                </td>
            </tr>
        </tbody>

        <template #modales>
            <Dialog v-model:open="abierto">
                <DialogContent class="sm:max-w-md">
                    <form class="space-y-4" @submit.prevent="guardar">
                        <DialogHeader>
                            <DialogTitle>{{
                                editando
                                    ? 'Editar Método de Pago'
                                    : 'Nuevo Método de Pago'
                            }}</DialogTitle>
                            <DialogDescription class="text-xs">
                                Estará disponible en todas las sucursales.
                            </DialogDescription>
                        </DialogHeader>

                        <div class="space-y-1.5">
                            <Label for="mp_nombre">Nombre *</Label>
                            <Input
                                id="mp_nombre"
                                v-model="form.nombre"
                                maxlength="50"
                                required
                            />
                            <InputError :message="form.errors.nombre" />
                        </div>
                        <div class="space-y-1.5">
                            <Label>Tipo *</Label>
                            <SearchSelect
                                v-model="form.tipo"
                                :options="tipos"
                            />
                            <InputError :message="form.errors.tipo" />
                        </div>
                        <label class="flex items-center gap-2 text-sm">
                            <input
                                v-model="form.requiere_referencia"
                                type="checkbox"
                                class="size-4"
                            />
                            Pedir número de operación
                        </label>
                        <label class="flex items-center gap-2 text-sm">
                            <input
                                v-model="form.requiere_comprobante_electronico"
                                type="checkbox"
                                class="size-4"
                            />
                            Exigir boleta o factura
                        </label>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                @click="abierto = false"
                                >Cancelar</Button
                            >
                            <Button type="submit" :disabled="form.processing"
                                >Guardar</Button
                            >
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </template>
    </CatalogoPagina>
</template>
