<script setup lang="ts">
import { Loader2, Search } from '@lucide/vue';
import { onBeforeUnmount, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SearchSelect } from '@/components/ui/select';
import { consultarJson } from '@/lib/facturacion';
import type { ClienteEmision } from '@/types/models/comprobante';

const props = defineProps<{
    esFactura: boolean;
    errores: Partial<Record<string, string>>;
    /** Las guías no llevan dirección del destinatario: la indica el punto de llegada. */
    sinDireccion?: boolean;
    etiquetaDocumento?: string;
    /** Reemplaza la consulta de RUC, p. ej. para traer además sus establecimientos. */
    buscarRuc?: (
        ruc: string,
    ) => Promise<{ nombre: string | null; direccion: string; aviso: string }>;
}>();

const cliente = defineModel<ClienteEmision>({ required: true });

const tiposBoleta = [
    { value: '0', label: 'Sin documento' },
    { value: '1', label: 'DNI' },
    { value: '6', label: 'RUC' },
    { value: '4', label: 'Carné de extranjería' },
    { value: '7', label: 'Pasaporte' },
];

const consultando = ref(false);
const aviso = ref('');
const sugerencias = ref<ClienteEmision[]>([]);
let temporizador: ReturnType<typeof setTimeout> | undefined;

function cambiarTipo(tipo: string): void {
    cliente.value = {
        tipo_documento: tipo,
        numero_documento: '',
        nombre: '',
        direccion: '',
    };
    aviso.value = '';
    sugerencias.value = [];
}

function elegir(elegido: ClienteEmision): void {
    cliente.value = {
        tipo_documento: elegido.tipo_documento,
        numero_documento: elegido.numero_documento ?? '',
        nombre: elegido.nombre,
        direccion: elegido.direccion ?? '',
    };
    sugerencias.value = [];
    aviso.value = '';
}

/** Busca en el catálogo mientras se escribe el nombre. */
function sugerir(texto: string): void {
    clearTimeout(temporizador);

    if (texto.trim().length < 2) {
        sugerencias.value = [];

        return;
    }

    temporizador = setTimeout(async () => {
        const encontrados = await consultarJson<ClienteEmision[]>(
            `/facturacion/clientes?q=${encodeURIComponent(texto.trim())}`,
        ).catch(() => []);
        sugerencias.value = props.esFactura
            ? encontrados.filter((c) => c.tipo_documento === '6')
            : encontrados;
    }, 300);
}

/** Primero el catálogo propio; si no está, RENIEC o SUNAT. */
async function buscar(): Promise<void> {
    const documento = cliente.value.numero_documento.trim();
    const tipo = cliente.value.tipo_documento;

    if (!documento || consultando.value) {
        return;
    }

    consultando.value = true;
    aviso.value = '';

    try {
        // Va antes del catálogo propio: ahí no están los establecimientos.
        if (props.buscarRuc && tipo === '6' && /^\d{11}$/.test(documento)) {
            const datos = await props.buscarRuc(documento);
            cliente.value.nombre = datos.nombre ?? '';
            cliente.value.direccion = datos.direccion;
            aviso.value = datos.aviso;

            return;
        }

        const guardados = await consultarJson<ClienteEmision[]>(
            `/facturacion/clientes?q=${encodeURIComponent(documento)}`,
        );
        const guardado = guardados.find(
            (c) =>
                c.numero_documento === documento && c.tipo_documento === tipo,
        );

        if (guardado) {
            elegir(guardado);

            return;
        }

        if (tipo === '1' && /^\d{8}$/.test(documento)) {
            const datos = await consultarJson<{
                nombre_completo: string | null;
                error: string | null;
            }>(`/api/dni/${documento}`);
            cliente.value.nombre = datos.nombre_completo ?? '';
            aviso.value = datos.error ?? '';
        } else if (tipo === '6' && /^\d{11}$/.test(documento)) {
            const datos = await consultarJson<{
                razon_social: string | null;
                direccion: string | null;
                estado: string | null;
                condicion: string | null;
                error: string | null;
            }>(`/api/ruc/${documento}`);
            cliente.value.nombre = datos.razon_social ?? '';
            cliente.value.direccion = datos.direccion ?? '';
            const observado = [datos.estado, datos.condicion].filter(
                (v) => v && !['ACTIVO', 'HABIDO'].includes(v),
            );
            aviso.value =
                datos.error ??
                (observado.length ? `SUNAT: ${observado.join(' · ')}` : '');
        } else {
            aviso.value =
                'Escribe un DNI de 8 dígitos o un RUC de 11 para consultar.';
        }
    } catch {
        aviso.value = 'No se pudo consultar. Completa los datos a mano.';
    } finally {
        consultando.value = false;
    }
}

onBeforeUnmount(() => clearTimeout(temporizador));
</script>

<template>
    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-12">
        <div class="space-y-1 sm:col-span-4">
            <Label class="text-xs">{{
                etiquetaDocumento ?? 'Documento del cliente'
            }}</Label>
            <SearchSelect
                :model-value="cliente.tipo_documento"
                :options="
                    esFactura ? [{ value: '6', label: 'RUC' }] : tiposBoleta
                "
                @update:model-value="cambiarTipo(String($event))"
            />
            <InputError :message="errores['cliente.tipo_documento']" />
        </div>

        <div class="space-y-1 sm:col-span-8">
            <Label class="text-xs">Número</Label>
            <div class="flex gap-1.5">
                <Input
                    v-model="cliente.numero_documento"
                    :disabled="cliente.tipo_documento === '0'"
                    :maxlength="cliente.tipo_documento === '6' ? 11 : 15"
                    :placeholder="
                        cliente.tipo_documento === '0'
                            ? '00000000'
                            : 'Número y Enter'
                    "
                    inputmode="numeric"
                    class="h-8 font-mono"
                    @keydown.enter.prevent="buscar"
                />
                <Button
                    type="button"
                    size="sm"
                    :disabled="consultando || cliente.tipo_documento === '0'"
                    @click="buscar"
                >
                    <Loader2 v-if="consultando" class="size-4 animate-spin" />
                    <Search v-else class="size-4" />
                    Buscar
                </Button>
            </div>
            <InputError :message="errores['cliente.numero_documento']" />
        </div>

        <div
            class="relative space-y-1"
            :class="sinDireccion ? 'sm:col-span-12' : 'sm:col-span-6'"
        >
            <Label class="text-xs">{{
                esFactura ? 'Razón social *' : 'Nombre'
            }}</Label>
            <Input
                v-model="cliente.nombre"
                maxlength="200"
                :placeholder="
                    cliente.tipo_documento === '0' ? 'CLIENTES VARIOS' : ''
                "
                autocomplete="off"
                class="h-8"
                @input="sugerir(cliente.nombre)"
                @keydown.escape="sugerencias = []"
                @blur="sugerencias = []"
            />
            <ul
                v-if="sugerencias.length"
                class="absolute z-30 max-h-56 w-full overflow-y-auto rounded-xs border border-border bg-popover p-1 shadow-md"
            >
                <li v-for="sugerencia in sugerencias" :key="sugerencia.nombre">
                    <button
                        type="button"
                        class="w-full cursor-pointer rounded-xs px-2 py-1.5 text-left text-xs hover:bg-accent"
                        @mousedown.prevent="elegir(sugerencia)"
                    >
                        <span class="font-semibold">{{
                            sugerencia.nombre
                        }}</span>
                        <span class="ml-1 font-mono text-muted-foreground">{{
                            sugerencia.numero_documento
                        }}</span>
                    </button>
                </li>
            </ul>
            <InputError :message="errores['cliente.nombre']" />
        </div>

        <div v-if="!sinDireccion" class="space-y-1 sm:col-span-6">
            <Label class="text-xs">Dirección</Label>
            <Input v-model="cliente.direccion" maxlength="200" class="h-8" />
            <InputError :message="errores['cliente.direccion']" />
        </div>

        <p
            v-if="aviso"
            class="text-xs text-amber-700 sm:col-span-12 dark:text-amber-300"
        >
            {{ aviso }}
        </p>
    </div>
</template>
