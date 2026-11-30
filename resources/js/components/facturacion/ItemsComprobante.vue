<script setup lang="ts">
import {
    Briefcase,
    Loader2,
    Package,
    Pencil,
    Plus,
    Search,
    Trash2,
} from '@lucide/vue';
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import MenuAcciones from '@/components/shared/MenuAcciones.vue';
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
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SearchSelect } from '@/components/ui/select';
import {
    consultarJson,
    dinero,
    esServicio,
    importeLinea,
    unidadesDe,
} from '@/lib/facturacion';
import type {
    LineaComprobante,
    ProductoEmision,
} from '@/types/models/comprobante';

const props = defineProps<{
    igv: number;
    icbper: number;
    moneda: string;
    errores: Partial<Record<string, string>>;
    /** Solo lectura: en las notas que devuelven todo, las líneas no se tocan. */
    bloqueado?: boolean;
}>();

const lineas = defineModel<LineaComprobante[]>({ required: true });

const afectaciones = [
    { value: '10', label: 'Gravado' },
    { value: '20', label: 'Exonerado' },
    { value: '30', label: 'Inafecto' },
];

const siguienteClave = () =>
    Math.max(0, ...lineas.value.map((l) => l.clave)) + 1;

// ── Búsqueda en el catálogo ─────────────────────────────────────────────────
const busqueda = ref('');
const resultados = ref<ProductoEmision[]>([]);
const abierto = ref(false);
const buscando = ref(false);
const marcado = ref(0);
let temporizador: ReturnType<typeof setTimeout> | undefined;

/** Texto al que corresponden `resultados`: la lista puede ir por detrás de lo escrito. */
let consultaMostrada: string | null = null;

async function consultar(): Promise<void> {
    const texto = busqueda.value.trim();
    buscando.value = true;
    const encontrados = await consultarJson<ProductoEmision[]>(
        `/facturacion/productos?q=${encodeURIComponent(texto)}`,
    ).catch(() => []);

    // Una respuesta atrasada no pisa la de lo que se está escribiendo ahora.
    if (texto === busqueda.value.trim()) {
        resultados.value = encontrados;
        consultaMostrada = texto;
        marcado.value = 0;
        buscando.value = false;
    }
}

function buscar(inmediato = false): void {
    clearTimeout(temporizador);
    abierto.value = true;
    temporizador = setTimeout(consultar, inmediato ? 0 : 250);
}

function agregar(producto: ProductoEmision): void {
    const existente = lineas.value.find(
        (l) => l.producto_id === producto.id && !l.gratuito,
    );

    if (existente) {
        existente.cantidad = Number(existente.cantidad) + 1;
    } else {
        lineas.value.push({
            clave: siguienteClave(),
            producto_id: producto.id,
            codigo: producto.codigo ?? '',
            descripcion: producto.nombre,
            unidad_medida: producto.unidad_medida,
            cantidad: 1,
            precio_unitario: Number(producto.precio_venta),
            descuento: 0,
            tipo_afectacion_igv: producto.tipo_afectacion_igv,
            gratuito: false,
            impuesto_bolsa: producto.impuesto_bolsa,
            codigo_detraccion: producto.codigo_detraccion,
        });
    }

    busqueda.value = '';
    consultaMostrada = null;
    abierto.value = false;
}

/** Enter, también el de un lector de código de barras: nunca agrega un resultado viejo. */
async function agregarMarcado(): Promise<void> {
    if (!abierto.value) {
        return;
    }

    if (consultaMostrada !== busqueda.value.trim()) {
        clearTimeout(temporizador);
        await consultar();

        if (consultaMostrada !== busqueda.value.trim()) {
            return;
        }
    }

    const producto = resultados.value[marcado.value];

    if (producto) {
        agregar(producto);
    }
}

function mover(paso: number): void {
    const total = resultados.value.length;
    marcado.value = total ? (marcado.value + paso + total) % total : 0;
}

onBeforeUnmount(() => clearTimeout(temporizador));

// ── Alta y edición de una línea (también ítems fuera del catálogo) ──────────
const dialogo = ref(false);
const editando = ref<number | null>(null);
const aviso = ref('');
const borrador = reactive<LineaComprobante>(lineaVacia());

function lineaVacia(): LineaComprobante {
    return {
        clave: 0,
        producto_id: null,
        codigo: '',
        descripcion: '',
        unidad_medida: 'NIU',
        cantidad: 1,
        precio_unitario: '',
        descuento: 0,
        tipo_afectacion_igv: '10',
        gratuito: false,
        impuesto_bolsa: false,
        codigo_detraccion: null,
    };
}

const borradorEsServicio = computed(() => esServicio(borrador.unidad_medida));

/** Un servicio se distingue por su unidad, y nunca lleva impuesto a las bolsas. */
function cambiarTipo(servicio: boolean): void {
    if (servicio === borradorEsServicio.value) {
        return;
    }

    borrador.unidad_medida = servicio ? 'ZZ' : 'NIU';
    borrador.impuesto_bolsa = false;
}

function abrirLinea(linea?: LineaComprobante, servicio = false): void {
    editando.value = linea?.clave ?? null;
    aviso.value = '';
    Object.assign(borrador, linea ? { ...linea } : lineaVacia());

    if (!linea && servicio) {
        cambiarTipo(true);
    }

    dialogo.value = true;
}

function guardarLinea(): void {
    if (
        !borrador.descripcion.trim() ||
        Number(borrador.cantidad) <= 0 ||
        Number(borrador.precio_unitario) <= 0
    ) {
        aviso.value = 'Completa la descripción, la cantidad y el precio.';

        return;
    }

    const linea = {
        ...borrador,
        descuento: borrador.gratuito ? 0 : borrador.descuento || 0,
    };

    if (editando.value === null) {
        lineas.value.push({ ...linea, clave: siguienteClave() });
    } else {
        const indice = lineas.value.findIndex(
            (l) => l.clave === editando.value,
        );
        lineas.value.splice(indice, 1, linea);
    }

    dialogo.value = false;
}

function quitar(clave: number): void {
    lineas.value = lineas.value.filter((l) => l.clave !== clave);
}

const erroresDeItems = computed(() =>
    Object.entries(props.errores)
        .filter(([campo]) => campo === 'items' || campo.startsWith('items.'))
        .map(([campo, mensaje]) => {
            const indice = campo.split('.')[1];

            return indice === undefined
                ? mensaje
                : `Ítem ${Number(indice) + 1}: ${mensaje}`;
        }),
);
</script>

<template>
    <div class="flex flex-col gap-2.5">
        <div v-if="!bloqueado" class="flex flex-wrap gap-2">
            <div class="relative min-w-52 flex-1">
                <Search
                    class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    v-model="busqueda"
                    placeholder="Buscar producto o servicio..."
                    class="pl-9"
                    autocomplete="off"
                    aria-label="Buscar producto o servicio"
                    @input="buscar()"
                    @focus="buscar(true)"
                    @blur="abierto = false"
                    @keydown.enter.prevent="agregarMarcado"
                    @keydown.down.prevent="mover(1)"
                    @keydown.up.prevent="mover(-1)"
                    @keydown.escape="abierto = false"
                />
                <div
                    v-if="abierto"
                    class="absolute z-30 mt-1 max-h-72 w-full overflow-y-auto rounded-xs border border-border bg-popover p-1 shadow-md"
                >
                    <p
                        v-if="!resultados.length"
                        class="flex items-center justify-center gap-2 px-2 py-3 text-xs text-muted-foreground"
                    >
                        <Loader2
                            v-if="buscando"
                            class="size-3.5 animate-spin"
                        />
                        {{ buscando ? 'Buscando…' : 'Sin resultados.' }}
                    </p>
                    <button
                        v-for="(producto, indice) in resultados"
                        :key="producto.id"
                        type="button"
                        class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-xs px-2 py-1.5 text-left text-xs"
                        :class="indice === marcado && 'bg-accent'"
                        @mouseenter="marcado = indice"
                        @mousedown.prevent="agregar(producto)"
                    >
                        <span>
                            <span
                                class="mr-1.5 font-mono text-muted-foreground"
                                >{{ producto.codigo }}</span
                            >{{ producto.nombre }}
                            <Badge
                                v-if="esServicio(producto.unidad_medida)"
                                variant="secondary"
                                class="ml-1"
                                >Servicio</Badge
                            >
                        </span>
                        <span class="shrink-0 font-mono font-semibold">{{
                            dinero(producto.precio_venta)
                        }}</span>
                    </button>
                </div>
            </div>
            <Button
                type="button"
                variant="outline"
                @click="abrirLinea(undefined, true)"
            >
                <Briefcase class="size-4" /> Servicio
            </Button>
            <Button type="button" variant="outline" @click="abrirLinea()">
                <Plus class="size-4" /> Ítem libre
            </Button>
        </div>

        <p
            v-if="moneda === 'USD'"
            class="text-xs text-amber-700 dark:text-amber-300"
        >
            Los precios del catálogo están en soles: ajústalos a dólares.
        </p>

        <div class="overflow-x-auto rounded-xs border border-border/80">
            <table class="w-full text-left text-sm">
                <thead class="bg-muted/40 text-xs text-muted-foreground">
                    <tr>
                        <th class="w-24 px-2 py-2">Cantidad</th>
                        <th class="px-2 py-2">Descripción</th>
                        <th class="w-28 px-2 py-2 text-right">P. unit.</th>
                        <th class="px-2 py-2 text-right">Importe</th>
                        <th class="px-2 py-2 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border/60">
                    <tr v-for="linea in lineas" :key="linea.clave">
                        <td class="px-2 py-1.5">
                            <Input
                                v-model="linea.cantidad"
                                type="number"
                                min="0"
                                :step="linea.impuesto_bolsa ? 1 : 'any'"
                                :disabled="bloqueado"
                                class="h-8 text-right font-mono"
                                :aria-label="`Cantidad de ${linea.descripcion}`"
                            />
                        </td>
                        <td class="px-2 py-1.5">
                            <div class="text-xs font-semibold">
                                {{ linea.descripcion }}
                            </div>
                            <div class="flex flex-wrap gap-1">
                                <Badge
                                    v-if="esServicio(linea.unidad_medida)"
                                    variant="outline"
                                    >Servicio</Badge
                                >
                                <Badge v-if="linea.gratuito" variant="secondary"
                                    >Gratuito</Badge
                                >
                                <Badge
                                    v-if="linea.tipo_afectacion_igv !== '10'"
                                    variant="secondary"
                                    >{{
                                        linea.tipo_afectacion_igv === '20'
                                            ? 'Exonerado'
                                            : 'Inafecto'
                                    }}</Badge
                                >
                                <Badge
                                    v-if="linea.impuesto_bolsa"
                                    variant="secondary"
                                    >ICBPER</Badge
                                >
                                <Badge
                                    v-if="Number(linea.descuento) > 0"
                                    variant="secondary"
                                    >Dscto.
                                    {{ dinero(linea.descuento, moneda) }}</Badge
                                >
                            </div>
                        </td>
                        <td class="px-2 py-1.5">
                            <Input
                                v-model="linea.precio_unitario"
                                type="number"
                                min="0"
                                step="0.01"
                                :disabled="bloqueado"
                                class="h-8 text-right font-mono"
                                :aria-label="`Precio de ${linea.descripcion}`"
                            />
                        </td>
                        <td class="px-2 py-1.5 text-right font-mono text-xs">
                            {{
                                importeLinea(
                                    linea,
                                    igv,
                                    icbper,
                                ).importe.toFixed(2)
                            }}
                        </td>
                        <td class="px-2 py-1.5 text-right">
                            <span
                                v-if="bloqueado"
                                class="text-xs text-muted-foreground"
                                >—</span
                            >
                            <MenuAcciones v-else :nombre="linea.descripcion">
                                <DropdownMenuItem @select="abrirLinea(linea)">
                                    <Pencil class="size-4" /> Editar
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    variant="destructive"
                                    @select="quitar(linea.clave)"
                                >
                                    <Trash2 class="size-4" /> Quitar
                                </DropdownMenuItem>
                            </MenuAcciones>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p
                v-if="!lineas.length"
                class="px-4 py-8 text-center text-xs text-muted-foreground"
            >
                Busca en el catálogo o agrega un servicio o un ítem libre.
            </p>
        </div>

        <ul v-if="erroresDeItems.length" class="text-xs text-destructive">
            <li v-for="mensaje in erroresDeItems" :key="mensaje">
                {{ mensaje }}
            </li>
        </ul>

        <Dialog v-model:open="dialogo">
            <DialogContent class="sm:max-w-2xl">
                <!-- Sin <form>: el diálogo vive dentro de la pantalla de emisión. -->
                <div class="space-y-4" @keydown.enter.prevent="guardarLinea">
                    <DialogHeader>
                        <DialogTitle>
                            {{ editando === null ? 'Agregar' : 'Editar' }}
                            {{ borradorEsServicio ? 'servicio' : 'producto' }}
                        </DialogTitle>
                        <DialogDescription class="text-xs">
                            El precio incluye IGV si el ítem es gravado. En un
                            ítem gratuito es su valor referencial.
                        </DialogDescription>
                    </DialogHeader>

                    <div class="grid grid-cols-2 gap-1.5">
                        <Button
                            type="button"
                            size="sm"
                            :variant="
                                borradorEsServicio ? 'outline' : 'default'
                            "
                            :aria-pressed="!borradorEsServicio"
                            @click="cambiarTipo(false)"
                        >
                            <Package class="size-4" /> Producto
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            :variant="
                                borradorEsServicio ? 'default' : 'outline'
                            "
                            :aria-pressed="borradorEsServicio"
                            @click="cambiarTipo(true)"
                        >
                            <Briefcase class="size-4" /> Servicio
                        </Button>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div class="space-y-1.5 sm:col-span-3">
                            <Label for="i_descripcion">Descripción *</Label>
                            <Input
                                id="i_descripcion"
                                v-model="borrador.descripcion"
                                maxlength="250"
                                :placeholder="
                                    borradorEsServicio
                                        ? 'Ej. Servicio de mantenimiento de noviembre'
                                        : undefined
                                "
                            />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="i_codigo">Código</Label>
                            <Input
                                id="i_codigo"
                                v-model="borrador.codigo"
                                maxlength="30"
                            />
                        </div>
                        <div class="space-y-1.5">
                            <Label>Unidad</Label>
                            <SearchSelect
                                v-model="borrador.unidad_medida"
                                :options="unidadesDe(borradorEsServicio)"
                            />
                        </div>
                        <div class="space-y-1.5">
                            <Label>IGV</Label>
                            <SearchSelect
                                v-model="borrador.tipo_afectacion_igv"
                                :options="afectaciones"
                            />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="i_cantidad">Cantidad *</Label>
                            <Input
                                id="i_cantidad"
                                v-model="borrador.cantidad"
                                type="number"
                                min="0"
                                step="any"
                            />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="i_precio">Precio unitario *</Label>
                            <Input
                                id="i_precio"
                                v-model="borrador.precio_unitario"
                                type="number"
                                min="0"
                                step="0.01"
                            />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="i_descuento">Descuento del ítem</Label>
                            <Input
                                id="i_descuento"
                                v-model="borrador.descuento"
                                type="number"
                                min="0"
                                step="0.01"
                                :disabled="borrador.gratuito"
                            />
                        </div>
                        <label
                            class="flex cursor-pointer items-center gap-2 text-sm"
                        >
                            <input
                                v-model="borrador.gratuito"
                                type="checkbox"
                                class="size-4 accent-primary"
                            />
                            Transferencia gratuita
                        </label>
                        <label
                            v-if="!borradorEsServicio"
                            class="flex cursor-pointer items-center gap-2 text-sm sm:col-span-2"
                        >
                            <input
                                v-model="borrador.impuesto_bolsa"
                                type="checkbox"
                                class="size-4 accent-primary"
                            />
                            Bolsa plástica (ICBPER)
                        </label>
                    </div>

                    <p v-if="aviso" class="text-xs text-destructive">
                        {{ aviso }}
                    </p>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="dialogo = false"
                            >Cancelar</Button
                        >
                        <Button type="button" @click="guardarLinea"
                            >Guardar ítem</Button
                        >
                    </DialogFooter>
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
