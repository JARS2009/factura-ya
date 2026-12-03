<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    Bot,
    CheckCircle2,
    KeyRound,
    Loader2,
    Pause,
    Pencil,
    Play,
    Plus,
    RotateCcw,
    Trash2,
    XCircle,
    Zap,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import ConfirmDialog from '@/components/shared/ConfirmDialog.vue';
import MenuAcciones from '@/components/shared/MenuAcciones.vue';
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

type Proveedor = 'gemini' | 'openai';

interface Clave {
    id: number;
    nombre: string;
    proveedor: Proveedor;
    base_url: string | null;
    modelo: string;
    clave: string;
    prioridad: number;
    activo: boolean;
    agotada_hasta: string | null;
    consultas_hoy: number;
    tokens_hoy: number;
    consultas_total: number;
    tokens_total: number;
    ultimo_uso: string | null;
    ultimo_error: string | null;
    ultimo_error_at: string | null;
}

interface Modelo {
    id: string;
    nombre: string;
    descripcion?: string | null;
    contexto?: number | null;
}

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Claves de IA', href: '/admin/ia' }],
    },
});

const props = defineProps<{
    claves: Clave[];
    modelos: Record<Proveedor, string[]>;
}>();

/** Petición JSON con el token CSRF vigente (la cookie se renueva al iniciar sesión). */
async function pedir<T>(
    metodo: 'POST' | 'PUT' | 'DELETE',
    url: string,
    cuerpo: Record<string, unknown> = {},
): Promise<T> {
    const cookie = document.cookie
        .split('; ')
        .find((c) => c.startsWith('XSRF-TOKEN='));
    const respuesta = await fetch(url, {
        method: metodo,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': decodeURIComponent(cookie?.slice(11) ?? ''),
        },
        body: metodo === 'DELETE' ? undefined : JSON.stringify(cuerpo),
    });
    const datos = await respuesta.json().catch(() => ({}));

    if (!respuesta.ok) {
        throw new Error(
            datos.mensaje ?? datos.message ?? 'No se pudo completar la acción.',
        );
    }

    return datos as T;
}

const claves = ref<Clave[]>([...props.claves]);
const ordenadas = computed(() =>
    [...claves.value].sort((a, b) => a.prioridad - b.prioridad || a.id - b.id),
);
const disponibles = computed(
    () => claves.value.filter((c) => c.activo && !c.agotada_hasta).length,
);
const consultasHoy = computed(() =>
    claves.value.reduce((suma, c) => suma + c.consultas_hoy, 0),
);

function reemplazar(clave: Clave): void {
    const indice = claves.value.findIndex((c) => c.id === clave.id);

    if (indice >= 0) {
        claves.value[indice] = clave;
    } else {
        claves.value.push(clave);
    }
}

// ── Formulario ──
const abierto = ref(false);
const guardando = ref(false);
const error = ref('');
const editando = ref<Clave | null>(null);
const form = ref({
    nombre: '',
    proveedor: 'gemini' as Proveedor,
    base_url: '',
    modelo: 'gemini-2.5-flash',
    api_key: '',
    prioridad: 1,
    activo: true,
});

const modelosDisponibles = ref<Modelo[]>([]);
const cargandoModelos = ref(false);
const mensajeModelos = ref('');
const errorModelos = ref(false);

const opcionesModelo = computed<Modelo[]>(() => {
    const lista = modelosDisponibles.value.length
        ? modelosDisponibles.value
        : (props.modelos[form.value.proveedor] ?? []).map((id) => ({
              id,
              nombre: id,
          }));

    return lista.some((m) => m.id === form.value.modelo) || !form.value.modelo
        ? lista
        : [{ id: form.value.modelo, nombre: form.value.modelo }, ...lista];
});

function nueva(): void {
    editando.value = null;
    error.value = '';
    form.value = {
        nombre: `Cuenta ${claves.value.length + 1}`,
        proveedor: 'gemini',
        base_url: '',
        modelo: 'gemini-2.5-flash',
        api_key: '',
        prioridad: Math.max(0, ...claves.value.map((c) => c.prioridad)) + 1,
        activo: true,
    };
    modelosDisponibles.value = [];
    mensajeModelos.value = '';
    errorModelos.value = false;
    abierto.value = true;
}

function editar(clave: Clave): void {
    editando.value = clave;
    error.value = '';
    form.value = {
        nombre: clave.nombre,
        proveedor: clave.proveedor,
        base_url: clave.base_url ?? '',
        modelo: clave.modelo,
        api_key: '',
        prioridad: clave.prioridad,
        activo: clave.activo,
    };
    modelosDisponibles.value = [];
    abierto.value = true;
    cargarModelos();
}

function cambiarProveedor(): void {
    form.value.modelo = props.modelos[form.value.proveedor][0];
    modelosDisponibles.value = [];
    cargarModelos();
}

/** Los modelos que el proveedor habilita para la clave escrita (o la guardada). */
async function cargarModelos(): Promise<void> {
    if (!form.value.api_key && !editando.value) {
        modelosDisponibles.value = [];
        mensajeModelos.value = '';

        return;
    }

    cargandoModelos.value = true;
    mensajeModelos.value = '';
    errorModelos.value = false;

    try {
        const datos = await pedir<{ modelos: Modelo[]; mensaje?: string }>(
            'POST',
            '/admin/ia/modelos',
            {
                proveedor: form.value.proveedor,
                api_key: form.value.api_key || null,
                clave_id: editando.value?.id ?? null,
                base_url:
                    form.value.proveedor === 'openai'
                        ? form.value.base_url || null
                        : null,
            },
        );
        modelosDisponibles.value = datos.modelos;
        mensajeModelos.value = datos.mensaje ?? '';

        // Si el modelo elegido no está en la lista, se propone un Flash estable.
        if (
            datos.modelos.length &&
            !datos.modelos.some((m) => m.id === form.value.modelo)
        ) {
            const estable = datos.modelos.find(
                (m) => m.id.includes('flash') && !/preview|exp|lite/.test(m.id),
            );
            form.value.modelo = (estable ?? datos.modelos[0]).id;
        }
    } catch (e) {
        modelosDisponibles.value = [];
        errorModelos.value = true;
        mensajeModelos.value = (e as Error).message;
    } finally {
        cargandoModelos.value = false;
    }
}

async function guardar(): Promise<void> {
    guardando.value = true;
    error.value = '';

    try {
        const datos = {
            ...form.value,
            base_url:
                form.value.proveedor === 'openai'
                    ? form.value.base_url || null
                    : null,
        };
        const respuesta = editando.value
            ? await pedir<{ clave: Clave }>(
                  'PUT',
                  `/admin/ia/claves/${editando.value.id}`,
                  datos,
              )
            : await pedir<{ clave: Clave }>('POST', '/admin/ia/claves', datos);
        reemplazar(respuesta.clave);
        abierto.value = false;
    } catch (e) {
        error.value = (e as Error).message;
    } finally {
        guardando.value = false;
    }
}

async function alternar(clave: Clave): Promise<void> {
    const respuesta = await pedir<{ clave: Clave }>(
        'PUT',
        `/admin/ia/claves/${clave.id}`,
        {
            nombre: clave.nombre,
            proveedor: clave.proveedor,
            base_url: clave.base_url,
            modelo: clave.modelo,
            prioridad: clave.prioridad,
            activo: !clave.activo,
        },
    );
    reemplazar(respuesta.clave);
}

// ── Eliminar ──
const claveAEliminar = ref<Clave | null>(null);
const eliminando = ref(false);

async function eliminar(): Promise<void> {
    const clave = claveAEliminar.value;

    if (!clave) {
        return;
    }

    eliminando.value = true;

    try {
        await pedir('DELETE', `/admin/ia/claves/${clave.id}`);
        claves.value = claves.value.filter((c) => c.id !== clave.id);
        claveAEliminar.value = null;
    } finally {
        eliminando.value = false;
    }
}

// ── Probar ──
const probando = ref<number | null>(null);
const resultadoPrueba = ref<Record<number, { ok: boolean; mensaje: string }>>(
    {},
);

async function probar(clave: Clave): Promise<void> {
    probando.value = clave.id;

    try {
        const datos = await pedir<{
            ok: boolean;
            mensaje: string;
            clave: Clave;
        }>('POST', `/admin/ia/claves/${clave.id}/probar`);
        resultadoPrueba.value[clave.id] = {
            ok: datos.ok,
            mensaje: datos.mensaje,
        };
        reemplazar(datos.clave);
    } catch (e) {
        resultadoPrueba.value[clave.id] = {
            ok: false,
            mensaje: (e as Error).message,
        };
    } finally {
        probando.value = null;
    }
}

async function reactivar(clave: Clave): Promise<void> {
    const datos = await pedir<{ clave: Clave }>(
        'POST',
        `/admin/ia/claves/${clave.id}/reactivar`,
    );
    reemplazar(datos.clave);
}

const miles = (n: number): string => new Intl.NumberFormat('es-PE').format(n);
</script>

<template>
    <Head title="Claves de IA" />

    <div class="flex-1 space-y-5 p-2.5 sm:p-3.5 lg:p-4">
        <div
            class="flex flex-col gap-3 border-b border-border/60 pb-4 sm:flex-row sm:items-start sm:justify-between"
        >
            <div class="space-y-1">
                <h1
                    class="flex items-center gap-2 text-2xl font-extrabold tracking-tight text-foreground"
                >
                    <Bot class="size-6 text-primary" /> Claves de IA
                </h1>
                <p class="max-w-3xl text-xs text-muted-foreground">
                    Las usan todos los clientes para entender los mensajes y
                    audios de WhatsApp. Se prueban en orden: cuando una llega a
                    su límite se salta y se usa la siguiente; la agotada vuelve
                    sola cuando se reinicia su cupo. Los audios solo los
                    entiende Gemini.
                </p>
            </div>
            <Button @click="nueva">
                <Plus class="size-4" /> Agregar clave
            </Button>
        </div>

        <div class="grid gap-3 sm:grid-cols-3">
            <div class="rounded-xs border bg-card p-4">
                <p class="text-xs text-muted-foreground">Claves</p>
                <p class="text-2xl font-bold">{{ claves.length }}</p>
            </div>
            <div class="rounded-xs border bg-card p-4">
                <p class="text-xs text-muted-foreground">Disponibles ahora</p>
                <p
                    class="text-2xl font-bold"
                    :class="
                        disponibles === 0 ? 'text-destructive' : 'text-primary'
                    "
                >
                    {{ disponibles }}
                </p>
            </div>
            <div class="rounded-xs border bg-card p-4">
                <p class="text-xs text-muted-foreground">Consultas hoy</p>
                <p class="text-2xl font-bold">{{ miles(consultasHoy) }}</p>
            </div>
        </div>

        <div class="overflow-x-auto rounded-xs border bg-card">
            <table class="w-full text-sm">
                <thead
                    class="border-b bg-muted/50 text-left text-xs text-muted-foreground uppercase"
                >
                    <tr>
                        <th class="w-16 px-3 py-2">Orden</th>
                        <th class="px-3 py-2">Clave</th>
                        <th class="hidden px-3 py-2 md:table-cell">Modelo</th>
                        <th class="px-3 py-2">Estado</th>
                        <th class="hidden px-3 py-2 text-right lg:table-cell">
                            Hoy
                        </th>
                        <th class="hidden px-3 py-2 text-right lg:table-cell">
                            Total
                        </th>
                        <th class="px-3 py-2 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="ordenadas.length === 0">
                        <td
                            colspan="7"
                            class="px-3 py-10 text-center text-muted-foreground"
                        >
                            <KeyRound class="mx-auto mb-2 size-8 opacity-40" />
                            Aún no hay claves. Crea una en Google AI Studio
                            (aistudio.google.com/apikey) y agrégala aquí.
                        </td>
                    </tr>
                    <tr
                        v-for="c in ordenadas"
                        :key="c.id"
                        class="border-b align-top last:border-0"
                        :class="{ 'opacity-60': !c.activo }"
                    >
                        <td class="px-3 py-3 font-mono text-muted-foreground">
                            {{ c.prioridad }}
                        </td>
                        <td class="px-3 py-3">
                            <p class="font-medium">{{ c.nombre }}</p>
                            <p class="font-mono text-xs text-muted-foreground">
                                {{
                                    c.proveedor === 'gemini'
                                        ? 'Gemini'
                                        : 'Compatible OpenAI'
                                }}
                                · {{ c.clave }}
                            </p>
                            <p
                                v-if="resultadoPrueba[c.id]"
                                class="mt-1 text-xs"
                                :class="
                                    resultadoPrueba[c.id].ok
                                        ? 'text-primary'
                                        : 'text-destructive'
                                "
                            >
                                {{ resultadoPrueba[c.id].mensaje }}
                            </p>
                        </td>
                        <td
                            class="hidden px-3 py-3 font-mono text-xs md:table-cell"
                        >
                            {{ c.modelo }}
                        </td>
                        <td class="px-3 py-3">
                            <span
                                v-if="!c.activo"
                                class="rounded-full bg-muted px-2 py-0.5 text-xs"
                                >Pausada</span
                            >
                            <span
                                v-else-if="c.agotada_hasta"
                                class="inline-flex items-center gap-1 rounded-full bg-destructive/10 px-2 py-0.5 text-xs text-destructive"
                                :title="c.ultimo_error ?? ''"
                            >
                                <XCircle class="size-3" /> Agotada hasta
                                {{ c.agotada_hasta }}
                            </span>
                            <span
                                v-else
                                class="inline-flex items-center gap-1 rounded-full bg-primary/10 px-2 py-0.5 text-xs text-primary"
                            >
                                <CheckCircle2 class="size-3" /> Disponible
                            </span>
                            <p
                                v-if="c.ultimo_error"
                                class="mt-1 line-clamp-2 max-w-xs text-xs text-muted-foreground"
                                :title="c.ultimo_error"
                            >
                                {{ c.ultimo_error_at }}: {{ c.ultimo_error }}
                            </p>
                        </td>
                        <td
                            class="hidden px-3 py-3 text-right tabular-nums lg:table-cell"
                        >
                            {{ miles(c.consultas_hoy) }} consultas
                            <p class="text-xs text-muted-foreground">
                                {{ miles(c.tokens_hoy) }} tokens
                            </p>
                        </td>
                        <td
                            class="hidden px-3 py-3 text-right tabular-nums lg:table-cell"
                        >
                            {{ miles(c.consultas_total) }}
                            <p class="text-xs text-muted-foreground">
                                {{ c.ultimo_uso ?? 'sin uso' }}
                            </p>
                        </td>
                        <td class="px-3 py-3 text-right">
                            <Loader2
                                v-if="probando === c.id"
                                class="mr-2 inline size-4 animate-spin text-muted-foreground"
                            />
                            <MenuAcciones :nombre="c.nombre">
                                <DropdownMenuItem
                                    :disabled="probando === c.id"
                                    @select="probar(c)"
                                >
                                    <Zap class="size-4" /> Probar
                                </DropdownMenuItem>
                                <DropdownMenuItem @select="editar(c)">
                                    <Pencil class="size-4" /> Editar
                                </DropdownMenuItem>
                                <DropdownMenuItem @select="alternar(c)">
                                    <component
                                        :is="c.activo ? Pause : Play"
                                        class="size-4"
                                    />
                                    {{ c.activo ? 'Pausar' : 'Activar' }}
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    v-if="c.agotada_hasta"
                                    @select="reactivar(c)"
                                >
                                    <RotateCcw class="size-4" /> Quitar marca de
                                    agotada
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    class="text-destructive"
                                    @select="claveAEliminar = c"
                                >
                                    <Trash2 class="size-4" /> Eliminar
                                </DropdownMenuItem>
                            </MenuAcciones>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Dialog v-model:open="abierto">
            <DialogContent
                class="w-[calc(100vw-2rem)] overflow-hidden rounded-xs sm:max-w-xl"
            >
                <DialogHeader>
                    <DialogTitle>
                        {{ editando ? 'Editar clave' : 'Agregar clave de IA' }}
                    </DialogTitle>
                    <DialogDescription>
                        La clave se guarda cifrada y nunca se vuelve a mostrar
                        completa.
                    </DialogDescription>
                </DialogHeader>

                <div class="grid min-w-0 gap-4">
                    <div class="grid min-w-0 grid-cols-3 gap-3">
                        <div class="col-span-2 grid min-w-0 gap-1.5">
                            <Label for="ia-nombre">Nombre</Label>
                            <Input
                                id="ia-nombre"
                                v-model="form.nombre"
                                placeholder="Cuenta 1"
                            />
                        </div>
                        <div class="grid min-w-0 gap-1.5">
                            <Label for="ia-orden">Orden</Label>
                            <Input
                                id="ia-orden"
                                v-model.number="form.prioridad"
                                type="number"
                                min="1"
                            />
                        </div>
                    </div>
                    <div class="grid min-w-0 gap-1.5">
                        <Label for="ia-proveedor">Proveedor</Label>
                        <select
                            id="ia-proveedor"
                            v-model="form.proveedor"
                            class="h-9 w-full min-w-0 truncate rounded-md border bg-background px-3 text-sm"
                            @change="cambiarProveedor"
                        >
                            <option value="gemini">
                                Google Gemini (AI Studio)
                            </option>
                            <option value="openai">
                                Compatible con OpenAI (Groq, Mistral,
                                OpenRouter…)
                            </option>
                        </select>
                    </div>
                    <div
                        v-if="form.proveedor === 'openai'"
                        class="grid gap-1.5"
                    >
                        <Label for="ia-base-url">URL base</Label>
                        <Input
                            id="ia-base-url"
                            v-model="form.base_url"
                            placeholder="https://api.groq.com/openai/v1"
                        />
                    </div>
                    <div class="grid min-w-0 gap-1.5">
                        <Label for="ia-api-key">API key</Label>
                        <Input
                            id="ia-api-key"
                            v-model="form.api_key"
                            type="password"
                            autocomplete="off"
                            :placeholder="
                                editando
                                    ? 'Déjala vacía para mantener la actual'
                                    : 'AIza…'
                            "
                            @change="cargarModelos"
                        />
                    </div>
                    <div class="grid min-w-0 gap-1.5">
                        <div class="flex items-center justify-between">
                            <Label for="ia-modelo">Modelo</Label>
                            <button
                                type="button"
                                class="flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground disabled:opacity-50"
                                :disabled="cargandoModelos"
                                @click="cargarModelos"
                            >
                                <Loader2
                                    v-if="cargandoModelos"
                                    class="size-3 animate-spin"
                                />
                                <RotateCcw v-else class="size-3" />
                                Cargar modelos de la clave
                            </button>
                        </div>
                        <select
                            id="ia-modelo"
                            v-model="form.modelo"
                            class="h-9 w-full min-w-0 truncate rounded-md border bg-background px-3 text-sm"
                        >
                            <option
                                v-for="m in opcionesModelo"
                                :key="m.id"
                                :value="m.id"
                            >
                                {{
                                    m.nombre === m.id
                                        ? m.id
                                        : `${m.nombre} (${m.id})`
                                }}{{
                                    m.contexto
                                        ? ` · ${miles(m.contexto)} tokens`
                                        : ''
                                }}
                            </option>
                        </select>
                        <p
                            class="text-xs"
                            :class="
                                errorModelos
                                    ? 'text-destructive'
                                    : 'text-muted-foreground'
                            "
                        >
                            {{
                                mensajeModelos ||
                                (modelosDisponibles.length
                                    ? `${modelosDisponibles.length} modelos disponibles para esta clave.`
                                    : 'Lista base: escribe la API key para ver todos los modelos que habilita.')
                            }}
                        </p>
                    </div>
                    <label class="flex items-center gap-2 text-sm">
                        <input v-model="form.activo" type="checkbox" />
                        Activa
                    </label>
                    <p v-if="error" class="text-sm text-destructive">
                        {{ error }}
                    </p>
                </div>

                <DialogFooter>
                    <Button variant="outline" @click="abierto = false">
                        Cancelar
                    </Button>
                    <Button :disabled="guardando" @click="guardar">
                        <Loader2 v-if="guardando" class="size-4 animate-spin" />
                        Guardar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <ConfirmDialog
            :open="claveAEliminar !== null"
            title="¿Eliminar la clave?"
            :description="`Se borrará «${claveAEliminar?.nombre ?? ''}». Si es la única, WhatsApp dejará de entender los mensajes.`"
            confirm-label="Eliminar"
            :processing="eliminando"
            @update:open="claveAEliminar = null"
            @confirm="eliminar"
        />
    </div>
</template>
