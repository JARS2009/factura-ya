<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Loader2 } from '@lucide/vue';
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
import type { Cliente } from '@/types/models/catalogo';
import type { PaginatedResponse } from '@/types/models/user';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Configuración', href: '/configuracion' },
            { title: 'Clientes', href: '/configuracion/clientes' },
        ],
    },
});

defineProps<{
    clientes: PaginatedResponse<Cliente>;
    filters: { search?: string };
}>();

const URL_BASE = '/configuracion/clientes';

const tiposDocumento = [
    { value: '1', label: 'DNI' },
    { value: '6', label: 'RUC' },
    { value: '4', label: 'Carnet de extranjería' },
    { value: '7', label: 'Pasaporte' },
    { value: '0', label: 'Sin documento' },
];
const nombreDocumento = (valor: string): string =>
    tiposDocumento.find((tipo) => tipo.value === valor)?.label ?? valor;

const abierto = ref(false);
const editando = ref<number | null>(null);
const form = useForm({
    tipo_documento: '1',
    numero_documento: '',
    nombre: '',
    direccion: '',
    telefono: '',
    email: '',
    is_active: true,
});

function abrir(cliente?: Cliente): void {
    editando.value = cliente?.id ?? null;
    form.clearErrors();
    errorConsulta.value = '';
    form.tipo_documento = cliente?.tipo_documento ?? '1';
    form.numero_documento = cliente?.numero_documento ?? '';
    form.nombre = cliente?.nombre ?? '';
    form.direccion = cliente?.direccion ?? '';
    form.telefono = cliente?.telefono ?? '';
    form.email = cliente?.email ?? '';
    form.is_active = cliente?.is_active ?? true;
    abierto.value = true;
}

// ── Autocompletado por DNI (RENIEC) o RUC (SUNAT) ───────────────────────────
const consultando = ref(false);
const errorConsulta = ref('');

/** Solo al escribir: abrir un cliente para editarlo no vuelve a consultar. */
async function consultarDocumento(): Promise<void> {
    errorConsulta.value = '';

    const numero = form.numero_documento.trim();
    const esDni = form.tipo_documento === '1' && /^\d{8}$/.test(numero);
    const esRuc = form.tipo_documento === '6' && /^\d{11}$/.test(numero);

    if (!esDni && !esRuc) {
        return;
    }

    consultando.value = true;

    try {
        const respuesta = await fetch(
            `/api/${esDni ? 'dni' : 'ruc'}/${numero}`,
            {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            },
        );
        const datos = await respuesta.json();

        // El número pudo cambiar mientras respondía el servicio.
        if (form.numero_documento.trim() !== numero) {
            return;
        }

        if (!datos.success) {
            errorConsulta.value =
                datos.error || 'No se encontraron datos del documento.';

            return;
        }

        form.nombre =
            (esDni ? datos.nombre_completo : datos.razon_social) || form.nombre;
        form.direccion = datos.direccion || form.direccion;
    } catch {
        errorConsulta.value = 'No se pudo consultar. Llena los datos a mano.';
    } finally {
        consultando.value = false;
    }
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
        titulo="Clientes"
        descripcion="Se usan al emitir boletas y facturas."
        nuevo-texto="Nuevo Cliente"
        placeholder="Buscar por nombre, documento, correo o teléfono..."
        :url="URL_BASE"
        :search="filters.search"
        :total="clientes.total"
        :links="clientes.links"
        @nuevo="abrir()"
    >
        <thead class="bg-muted/40 text-xs text-muted-foreground uppercase">
            <tr>
                <th class="px-4 py-3">Documento</th>
                <th class="px-4 py-3">Nombre / Razón social</th>
                <th class="px-4 py-3">Contacto</th>
                <th class="px-4 py-3">Estado</th>
                <th class="px-4 py-3 text-right">Acciones</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-border/60">
            <tr v-for="cliente in clientes.data" :key="cliente.id">
                <td class="px-4 py-2.5 text-xs">
                    {{ nombreDocumento(cliente.tipo_documento) }}
                    <div class="font-mono">{{ cliente.numero_documento }}</div>
                </td>
                <td class="px-4 py-2.5">
                    <div class="font-semibold">{{ cliente.nombre }}</div>
                    <div class="text-xs text-muted-foreground">
                        {{ cliente.direccion }}
                    </div>
                </td>
                <td class="px-4 py-2.5 text-xs text-muted-foreground">
                    <div>{{ cliente.telefono }}</div>
                    <div>{{ cliente.email }}</div>
                </td>
                <td class="px-4 py-2.5">
                    <Badge
                        :variant="cliente.is_active ? 'default' : 'secondary'"
                        >{{ cliente.is_active ? 'Activo' : 'Inactivo' }}</Badge
                    >
                </td>
                <td class="px-4 py-2.5">
                    <AccionesRegistro
                        :url="`${URL_BASE}/${cliente.id}`"
                        :nombre="cliente.nombre"
                        :activo="cliente.is_active"
                        @editar="abrir(cliente)"
                    />
                </td>
            </tr>
        </tbody>

        <template #modales>
            <Dialog v-model:open="abierto">
                <DialogContent class="sm:max-w-2xl">
                    <form class="space-y-4" @submit.prevent="guardar">
                        <DialogHeader>
                            <DialogTitle>{{
                                editando ? 'Editar Cliente' : 'Nuevo Cliente'
                            }}</DialogTitle>
                            <DialogDescription class="text-xs">
                                Con DNI o RUC los datos se completan solos.
                            </DialogDescription>
                        </DialogHeader>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div class="space-y-1.5">
                                <Label>Tipo de documento *</Label>
                                <SearchSelect
                                    v-model="form.tipo_documento"
                                    :options="tiposDocumento"
                                    @update:model-value="consultarDocumento"
                                />
                                <InputError
                                    :message="form.errors.tipo_documento"
                                />
                            </div>
                            <div class="space-y-1.5">
                                <Label
                                    for="c_numero"
                                    class="flex items-center gap-1.5"
                                >
                                    Número de documento
                                    <Loader2
                                        v-if="consultando"
                                        class="size-3.5 animate-spin"
                                    />
                                </Label>
                                <Input
                                    id="c_numero"
                                    v-model="form.numero_documento"
                                    maxlength="20"
                                    :required="form.tipo_documento !== '0'"
                                    @input="consultarDocumento"
                                />
                                <InputError
                                    :message="
                                        form.errors.numero_documento ||
                                        errorConsulta
                                    "
                                />
                            </div>
                            <div class="space-y-1.5 sm:col-span-2">
                                <Label for="c_nombre"
                                    >Nombre o razón social *</Label
                                >
                                <Input
                                    id="c_nombre"
                                    v-model="form.nombre"
                                    maxlength="200"
                                    required
                                />
                                <InputError :message="form.errors.nombre" />
                            </div>
                            <div class="space-y-1.5 sm:col-span-2">
                                <Label for="c_direccion">Dirección</Label>
                                <Input
                                    id="c_direccion"
                                    v-model="form.direccion"
                                    maxlength="500"
                                />
                                <InputError :message="form.errors.direccion" />
                            </div>
                            <div class="space-y-1.5">
                                <Label for="c_telefono">Teléfono</Label>
                                <Input
                                    id="c_telefono"
                                    v-model="form.telefono"
                                    maxlength="20"
                                />
                                <InputError :message="form.errors.telefono" />
                            </div>
                            <div class="space-y-1.5">
                                <Label for="c_email">Correo</Label>
                                <Input
                                    id="c_email"
                                    v-model="form.email"
                                    type="email"
                                    maxlength="100"
                                />
                                <InputError :message="form.errors.email" />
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
