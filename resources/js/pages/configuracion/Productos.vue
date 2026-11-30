<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Briefcase, Package } from '@lucide/vue';
import { computed, ref } from 'vue';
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
import { esServicio, unidadesDe } from '@/lib/facturacion';
import type { Producto } from '@/types/models/catalogo';
import type { PaginatedResponse } from '@/types/models/user';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Configuración', href: '/configuracion' },
            {
                title: 'Catálogo de Productos',
                href: '/configuracion/productos',
            },
        ],
    },
});

defineProps<{
    productos: PaginatedResponse<Producto>;
    categorias: string[];
    detracciones: { value: string; label: string }[];
    filters: { search?: string };
}>();

const URL_BASE = '/configuracion/productos';

const afectaciones = [
    { value: '10', label: 'Gravado (con IGV)' },
    { value: '20', label: 'Exonerado' },
    { value: '30', label: 'Inafecto' },
];

const abierto = ref(false);
const editando = ref<number | null>(null);
const form = useForm({
    codigo: '',
    nombre: '',
    descripcion: '',
    categoria: '',
    unidad_medida: 'NIU',
    tipo_afectacion_igv: '10',
    precio_venta: '' as string | number,
    impuesto_bolsa: false,
    codigo_detraccion: '' as string,
    is_active: true,
});

const servicio = computed(() => esServicio(form.unidad_medida));

function cambiarTipo(aServicio: boolean): void {
    if (aServicio === servicio.value) {
        return;
    }

    form.unidad_medida = aServicio ? 'ZZ' : 'NIU';
    form.impuesto_bolsa = false;
}

function abrir(producto?: Producto): void {
    editando.value = producto?.id ?? null;
    form.clearErrors();
    form.codigo = producto?.codigo ?? '';
    form.nombre = producto?.nombre ?? '';
    form.descripcion = producto?.descripcion ?? '';
    form.categoria = producto?.categoria ?? '';
    form.unidad_medida = producto?.unidad_medida ?? 'NIU';
    form.tipo_afectacion_igv = producto?.tipo_afectacion_igv ?? '10';
    form.precio_venta = producto?.precio_venta ?? '';
    form.impuesto_bolsa = producto?.impuesto_bolsa ?? false;
    form.codigo_detraccion = producto?.codigo_detraccion ?? '';
    form.is_active = producto?.is_active ?? true;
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
        titulo="Catálogo de Productos"
        descripcion="Productos y servicios que aparecen al vender."
        nuevo-texto="Nuevo Producto"
        placeholder="Buscar por nombre, código o categoría..."
        :url="URL_BASE"
        :search="filters.search"
        :total="productos.total"
        :links="productos.links"
        @nuevo="abrir()"
    >
        <thead class="bg-muted/40 text-xs text-muted-foreground uppercase">
            <tr>
                <th class="px-4 py-3">Código</th>
                <th class="px-4 py-3">Producto</th>
                <th class="px-4 py-3">Unidad</th>
                <th class="px-4 py-3 text-right">Precio</th>
                <th class="px-4 py-3">Estado</th>
                <th class="px-4 py-3 text-right">Acciones</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-border/60">
            <tr v-for="producto in productos.data" :key="producto.id">
                <td class="px-4 py-2.5 font-mono text-xs">
                    {{ producto.codigo ?? '—' }}
                </td>
                <td class="px-4 py-2.5">
                    <div class="font-semibold">{{ producto.nombre }}</div>
                    <div class="text-xs text-muted-foreground">
                        {{ producto.categoria }}
                    </div>
                </td>
                <td class="px-4 py-2.5 text-xs">
                    {{ producto.unidad_medida }}
                    <Badge
                        v-if="esServicio(producto.unidad_medida)"
                        variant="outline"
                        class="ml-1"
                        >Servicio</Badge
                    >
                </td>
                <td class="px-4 py-2.5 text-right font-mono">
                    S/ {{ producto.precio_venta }}
                </td>
                <td class="px-4 py-2.5">
                    <Badge
                        :variant="producto.is_active ? 'default' : 'secondary'"
                        >{{ producto.is_active ? 'Activo' : 'Inactivo' }}</Badge
                    >
                </td>
                <td class="px-4 py-2.5">
                    <AccionesRegistro
                        :url="`${URL_BASE}/${producto.id}`"
                        :nombre="producto.nombre"
                        :activo="producto.is_active"
                        @editar="abrir(producto)"
                    />
                </td>
            </tr>
        </tbody>

        <template #modales>
            <Dialog v-model:open="abierto">
                <DialogContent class="sm:max-w-2xl">
                    <form class="space-y-4" @submit.prevent="guardar">
                        <DialogHeader>
                            <DialogTitle>
                                {{ editando ? 'Editar' : 'Nuevo' }}
                                {{ servicio ? 'Servicio' : 'Producto' }}
                            </DialogTitle>
                            <DialogDescription class="text-xs">
                                El precio incluye IGV cuando está gravado.
                            </DialogDescription>
                        </DialogHeader>

                        <div class="grid grid-cols-2 gap-1.5">
                            <Button
                                type="button"
                                size="sm"
                                :variant="servicio ? 'outline' : 'default'"
                                :aria-pressed="!servicio"
                                @click="cambiarTipo(false)"
                            >
                                <Package class="size-4" /> Producto
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                :variant="servicio ? 'default' : 'outline'"
                                :aria-pressed="servicio"
                                @click="cambiarTipo(true)"
                            >
                                <Briefcase class="size-4" /> Servicio
                            </Button>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div class="space-y-1.5">
                                <Label for="p_codigo">Código</Label>
                                <Input
                                    id="p_codigo"
                                    v-model="form.codigo"
                                    maxlength="30"
                                />
                                <InputError :message="form.errors.codigo" />
                            </div>
                            <div class="space-y-1.5 sm:col-span-2">
                                <Label for="p_nombre">Nombre *</Label>
                                <Input
                                    id="p_nombre"
                                    v-model="form.nombre"
                                    maxlength="200"
                                    required
                                />
                                <InputError :message="form.errors.nombre" />
                            </div>
                            <div class="space-y-1.5">
                                <Label for="p_categoria">Categoría</Label>
                                <Input
                                    id="p_categoria"
                                    v-model="form.categoria"
                                    list="p_categorias"
                                    maxlength="100"
                                />
                                <datalist id="p_categorias">
                                    <option
                                        v-for="categoria in categorias"
                                        :key="categoria"
                                        :value="categoria"
                                    />
                                </datalist>
                                <InputError :message="form.errors.categoria" />
                            </div>
                            <div class="space-y-1.5">
                                <Label>Unidad de medida *</Label>
                                <SearchSelect
                                    v-model="form.unidad_medida"
                                    :options="unidadesDe(servicio)"
                                />
                                <InputError
                                    :message="
                                        form.errors.unidad_medida ??
                                        form.errors.impuesto_bolsa
                                    "
                                />
                            </div>
                            <div class="space-y-1.5">
                                <Label>IGV *</Label>
                                <SearchSelect
                                    v-model="form.tipo_afectacion_igv"
                                    :options="afectaciones"
                                />
                                <InputError
                                    :message="form.errors.tipo_afectacion_igv"
                                />
                            </div>
                            <div class="space-y-1.5">
                                <Label for="p_precio"
                                    >Precio de venta (S/) *</Label
                                >
                                <Input
                                    id="p_precio"
                                    v-model="form.precio_venta"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    required
                                />
                                <InputError
                                    :message="form.errors.precio_venta"
                                />
                            </div>
                            <div class="space-y-1.5 sm:col-span-2">
                                <Label>Detracción (si corresponde)</Label>
                                <SearchSelect
                                    v-model="form.codigo_detraccion"
                                    :options="[
                                        { value: '', label: 'No sujeto' },
                                        ...detracciones,
                                    ]"
                                    placeholder="No sujeto"
                                />
                                <InputError
                                    :message="form.errors.codigo_detraccion"
                                />
                            </div>
                            <label
                                v-if="!servicio"
                                class="flex cursor-pointer items-center gap-2 self-end pb-2 text-sm"
                            >
                                <input
                                    v-model="form.impuesto_bolsa"
                                    type="checkbox"
                                    class="size-4 accent-primary"
                                />
                                Bolsa plástica (ICBPER)
                            </label>
                            <div class="space-y-1.5 sm:col-span-3">
                                <Label for="p_descripcion">Descripción</Label>
                                <Input
                                    id="p_descripcion"
                                    v-model="form.descripcion"
                                    maxlength="1000"
                                />
                                <InputError
                                    :message="form.errors.descripcion"
                                />
                            </div>
                        </div>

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
