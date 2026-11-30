<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Ban,
    Calendar,
    CheckCircle2,
    ChevronDown,
    Clock,
    FileMinus2,
    FilePlus2,
    FileText,
    FileX,
    Loader2,
    Printer,
    Receipt,
    RefreshCw,
    Search,
    Send,
    X,
    XCircle,
} from '@lucide/vue';
import { ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import ModalAnularComprobante from '@/components/facturacion/ModalAnularComprobante.vue';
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
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { enviarJson } from '@/lib/facturacion';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: '/dashboard' },
            { title: 'Comprobantes', href: '/facturacion/comprobantes' },
        ],
    },
});

interface BajaInfo {
    id: number;
    identifier: string;
    status: string;
    ticket_sunat: string | null;
    error_message: string | null;
    motivo: string;
}

interface ComprobanteItem {
    id: number;
    tipo_documento: string;
    tipo_label: string;
    serie: string;
    correlativo: number;
    numero: string;
    fecha_emision: string;
    moneda: string;
    forma_pago: string;
    metodo_pago: string | null;
    cliente_tipo_documento: string;
    cliente_numero_documento: string;
    cliente_nombre: string;
    mto_imp_venta: number;
    metodo_emision: string;
    entorno: string;
    estado: 'aceptado' | 'pendiente' | 'rechazado' | 'anulado';
    sunat_codigo: string | null;
    sunat_mensaje: string | null;
    sunat_notas: string[];
    hash: string | null;
    tiene_xml: boolean;
    tiene_cdr: boolean;
    usuario: string | null;
    baja: BajaInfo | null;
    modifica: string | null;
    impedimento_anulacion: string | null;
    admite_notas: boolean;
}

interface PaginatedComprobantes {
    data: ComprobanteItem[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
}

interface Resumen {
    total: number;
    aceptados: number;
    pendientes: number;
    rechazados: number;
    anulados: number;
    boletas: number;
    facturas: number;
}

interface VoidedPendiente {
    id: number;
    identifier: string;
    status: string;
    ticket_sunat: string | null;
    attempts: number;
    metodo_emision: string;
    comprobantes: string[];
}

const props = defineProps<{
    comprobantes: PaginatedComprobantes;
    resumen: Resumen;
    voidedPendientes: VoidedPendiente[];
    filters: {
        search: string;
        tipo: string;
        estado: string;
        fecha_desde: string;
        fecha_hasta: string;
    };
}>();

// ── Helpers de fecha y formato ─────────────────────────────────────────────
function formatToLocalDate(d: Date): string {
    const year = d.getFullYear();
    const month = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
}

function getToday(): string {
    return formatToLocalDate(new Date());
}

function getYesterday(): string {
    const d = new Date();
    d.setDate(d.getDate() - 1);

    return formatToLocalDate(d);
}

function getNDaysAgo(days: number): string {
    const d = new Date();
    d.setDate(d.getDate() - days);

    return formatToLocalDate(d);
}

function getFirstDayOfMonth(): string {
    const d = new Date();

    return formatToLocalDate(new Date(d.getFullYear(), d.getMonth(), 1));
}

function formatMoney(value: number, moneda: string): string {
    const simbolo = moneda === 'USD' ? 'US$' : 'S/';

    return `${simbolo} ${Number(value ?? 0).toFixed(2)}`;
}

function formatDateTime(value: string): string {
    const d = new Date(value);

    return d.toLocaleString('es-PE', {
        dateStyle: 'short',
        timeStyle: 'short',
    });
}

// ── Filtros ────────────────────────────────────────────────────────────────
const search = ref(props.filters.search ?? '');
const filtroTipo = ref(props.filters.tipo ?? '');
const filtroEstado = ref(props.filters.estado ?? '');
const filtroFechaDesde = ref(props.filters.fecha_desde ?? '');
const filtroFechaHasta = ref(props.filters.fecha_hasta ?? '');

let searchTimer: ReturnType<typeof setTimeout> | null = null;

function aplicarFiltros(): void {
    router.get(
        '/facturacion/comprobantes',
        {
            search: search.value || undefined,
            tipo: filtroTipo.value || undefined,
            estado: filtroEstado.value || undefined,
            fecha_desde: filtroFechaDesde.value,
            fecha_hasta: filtroFechaHasta.value,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

watch(search, () => {
    if (searchTimer) {
        clearTimeout(searchTimer);
    }
    searchTimer = setTimeout(aplicarFiltros, 350);
});

watch([filtroTipo, filtroEstado, filtroFechaDesde, filtroFechaHasta], () => {
    aplicarFiltros();
});

function aplicarPreset(
    preset: 'hoy' | 'ayer' | '7dias' | 'mes' | 'todos',
): void {
    if (preset === 'hoy') {
        filtroFechaDesde.value = getToday();
        filtroFechaHasta.value = getToday();
    } else if (preset === 'ayer') {
        filtroFechaDesde.value = getYesterday();
        filtroFechaHasta.value = getYesterday();
    } else if (preset === '7dias') {
        filtroFechaDesde.value = getNDaysAgo(6);
        filtroFechaHasta.value = getToday();
    } else if (preset === 'mes') {
        filtroFechaDesde.value = getFirstDayOfMonth();
        filtroFechaHasta.value = getToday();
    } else {
        filtroFechaDesde.value = '';
        filtroFechaHasta.value = '';
    }
}

function presetActivo(
    preset: 'hoy' | 'ayer' | '7dias' | 'mes' | 'todos',
): boolean {
    if (preset === 'hoy') {
        return (
            filtroFechaDesde.value === getToday() &&
            filtroFechaHasta.value === getToday()
        );
    }
    if (preset === 'ayer') {
        return (
            filtroFechaDesde.value === getYesterday() &&
            filtroFechaHasta.value === getYesterday()
        );
    }
    if (preset === '7dias') {
        return (
            filtroFechaDesde.value === getNDaysAgo(6) &&
            filtroFechaHasta.value === getToday()
        );
    }
    if (preset === 'mes') {
        return (
            filtroFechaDesde.value === getFirstDayOfMonth() &&
            filtroFechaHasta.value === getToday()
        );
    }

    return filtroFechaDesde.value === '' && filtroFechaHasta.value === '';
}

// ── Estado SUNAT badge ─────────────────────────────────────────────────────
function getEstadoBadge(c: ComprobanteItem) {
    if (c.estado === 'anulado') {
        return {
            label: 'Anulado',
            icon: Ban,
            class: 'border-slate-300 bg-slate-100 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300',
        };
    }

    if (
        c.baja &&
        (c.baja.status === 'pending' || c.baja.status === 'processing')
    ) {
        return {
            label: 'Baja en proceso',
            icon: Loader2,
            spin: true,
            class: 'border-amber-300 bg-amber-50 text-amber-700 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-400',
        };
    }

    if (c.estado === 'aceptado') {
        return {
            label: 'Aceptado',
            icon: CheckCircle2,
            class: 'border-emerald-300 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-400',
        };
    }

    if (c.estado === 'rechazado') {
        return {
            label: 'Rechazado',
            icon: XCircle,
            class: 'border-red-300 bg-red-50 text-red-700 dark:border-red-800 dark:bg-red-950/40 dark:text-red-400',
        };
    }

    return {
        label: 'Pendiente',
        icon: Clock,
        class: 'border-amber-300 bg-amber-50 text-amber-700 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-400',
    };
}

/** El servidor decide: estado, plazo de 7 días, notas vigentes y bajas en curso. */
function puedeAnular(c: ComprobanteItem): boolean {
    return c.impedimento_anulacion === null;
}

// ── Acciones ───────────────────────────────────────────────────────────────
const showModalCdr = ref(false);
const comprobanteCdr = ref<ComprobanteItem | null>(null);

const showModalAnular = ref(false);
const comprobanteAnular = ref<ComprobanteItem | null>(null);

const reintentandoId = ref<number | null>(null);
const consultandoBajaId = ref<number | null>(null);

function abrirModalCdr(c: ComprobanteItem): void {
    comprobanteCdr.value = c;
    showModalCdr.value = true;
}

function abrirModalAnular(c: ComprobanteItem): void {
    comprobanteAnular.value = c;
    showModalAnular.value = true;
}

function recargar(): void {
    router.reload({
        only: ['comprobantes', 'resumen', 'voidedPendientes'],
    });
}

function reintentarEnvio(c: ComprobanteItem): void {
    if (reintentandoId.value !== null) {
        return;
    }

    reintentandoId.value = c.id;
    const metodo = c.metodo_emision === 'pse' ? 'pse' : 'certificado';

    router.post(
        `/facturacion/${metodo}/comprobantes/${c.id}/reintentar`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                reintentandoId.value = null;
            },
        },
    );
}

async function consultarBaja(voidedId: number): Promise<void> {
    if (consultandoBajaId.value !== null) {
        return;
    }

    consultandoBajaId.value = voidedId;

    try {
        const { ok, datos: data } = await enviarJson<{
            success?: boolean;
            status?: string;
            message?: string;
            error?: string;
        }>(`/facturacion/bajas/${voidedId}/consultar`);

        if (!ok || data?.success === false) {
            toast.error(
                data?.error || 'SUNAT rechazó la comunicación de baja.',
            );
        } else if (data?.status === 'accepted') {
            toast.success(
                data?.message || 'Comprobante anulado correctamente.',
            );
        } else {
            toast.info(data?.message || 'La baja aún está en proceso.');
        }

        recargar();
    } catch {
        toast.error('Error de conexión al consultar el estado de la baja.');
    } finally {
        consultandoBajaId.value = null;
    }
}
</script>

<template>
    <Head title="Comprobantes Electrónicos" />

    <div class="flex flex-1 flex-col gap-4 p-3 sm:p-4 lg:p-5">
        <!-- ── ENCABEZADO Y PRESETS ─────────────────────────────────────── -->
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h1
                    class="text-xl font-extrabold tracking-tight text-foreground sm:text-2xl"
                >
                    Comprobantes Electrónicos
                </h1>
                <p class="text-xs text-muted-foreground">
                    Consulta boletas, facturas y notas, descarga PDF / XML /
                    CDR, emite notas y gestiona anulaciones ante SUNAT.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <div
                    class="inline-flex items-center rounded-xs border border-border bg-muted/40 p-0.5"
                >
                    <button
                        v-for="preset in [
                            'hoy',
                            'ayer',
                            '7dias',
                            'mes',
                            'todos',
                        ] as const"
                        :key="preset"
                        type="button"
                        class="cursor-pointer rounded-xs px-2.5 py-1 text-xs font-semibold transition-colors"
                        :class="
                            presetActivo(preset)
                                ? 'bg-background text-foreground shadow-2xs'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="aplicarPreset(preset)"
                    >
                        {{
                            preset === 'hoy'
                                ? 'Hoy'
                                : preset === 'ayer'
                                  ? 'Ayer'
                                  : preset === '7dias'
                                    ? '7 Días'
                                    : preset === 'mes'
                                      ? 'Este Mes'
                                      : 'Todos'
                        }}
                    </button>
                </div>

                <Button
                    as-child
                    size="sm"
                    class="h-8 gap-1.5 rounded-xs text-xs font-semibold"
                >
                    <Link href="/facturacion/emitir">
                        <FilePlus2 class="size-3.5" />
                        <span>Emitir</span>
                    </Link>
                </Button>
            </div>
        </div>

        <!-- ── TARJETAS RESUMEN ─────────────────────────────────────────── -->
        <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4 lg:grid-cols-7">
            <div
                class="rounded-xs border-2 border-primary/30 bg-primary/5 p-3 shadow-xs"
            >
                <div
                    class="text-[10px] font-bold tracking-wider text-muted-foreground uppercase"
                >
                    Total
                </div>
                <div
                    class="mt-0.5 font-mono text-xl font-black text-foreground"
                >
                    {{ resumen.total }}
                </div>
            </div>
            <div
                class="rounded-xs border border-emerald-500/20 bg-emerald-500/5 p-3 shadow-xs"
            >
                <div class="flex items-center gap-1">
                    <CheckCircle2 class="size-3 text-emerald-600" />
                    <span
                        class="text-[10px] font-bold tracking-wider text-emerald-700 uppercase dark:text-emerald-400"
                        >Aceptados</span
                    >
                </div>
                <div
                    class="mt-0.5 font-mono text-xl font-black text-emerald-700 dark:text-emerald-400"
                >
                    {{ resumen.aceptados }}
                </div>
            </div>
            <div
                class="rounded-xs border border-amber-500/20 bg-amber-500/5 p-3 shadow-xs"
            >
                <div class="flex items-center gap-1">
                    <Clock class="size-3 text-amber-600" />
                    <span
                        class="text-[10px] font-bold tracking-wider text-amber-700 uppercase dark:text-amber-400"
                        >Pendientes</span
                    >
                </div>
                <div
                    class="mt-0.5 font-mono text-xl font-black text-amber-700 dark:text-amber-400"
                >
                    {{ resumen.pendientes }}
                </div>
            </div>
            <div
                class="rounded-xs border border-red-500/20 bg-red-500/5 p-3 shadow-xs"
            >
                <div class="flex items-center gap-1">
                    <XCircle class="size-3 text-red-600" />
                    <span
                        class="text-[10px] font-bold tracking-wider text-red-700 uppercase dark:text-red-400"
                        >Rechazados</span
                    >
                </div>
                <div
                    class="mt-0.5 font-mono text-xl font-black text-red-700 dark:text-red-400"
                >
                    {{ resumen.rechazados }}
                </div>
            </div>
            <div
                class="rounded-xs border border-slate-500/20 bg-slate-500/5 p-3 shadow-xs"
            >
                <div class="flex items-center gap-1">
                    <Ban class="size-3 text-slate-500" />
                    <span
                        class="text-[10px] font-bold tracking-wider text-slate-600 uppercase dark:text-slate-400"
                        >Anulados</span
                    >
                </div>
                <div
                    class="mt-0.5 font-mono text-xl font-black text-slate-600 dark:text-slate-400"
                >
                    {{ resumen.anulados }}
                </div>
            </div>
            <div
                class="rounded-xs border border-sky-500/20 bg-sky-500/5 p-3 shadow-xs"
            >
                <div class="flex items-center gap-1">
                    <Receipt class="size-3 text-sky-600" />
                    <span
                        class="text-[10px] font-bold tracking-wider text-sky-700 uppercase dark:text-sky-400"
                        >Boletas</span
                    >
                </div>
                <div
                    class="mt-0.5 font-mono text-xl font-black text-sky-700 dark:text-sky-400"
                >
                    {{ resumen.boletas }}
                </div>
            </div>
            <div
                class="rounded-xs border border-purple-500/20 bg-purple-500/5 p-3 shadow-xs"
            >
                <div class="flex items-center gap-1">
                    <FileText class="size-3 text-purple-600" />
                    <span
                        class="text-[10px] font-bold tracking-wider text-purple-700 uppercase dark:text-purple-400"
                        >Facturas</span
                    >
                </div>
                <div
                    class="mt-0.5 font-mono text-xl font-black text-purple-700 dark:text-purple-400"
                >
                    {{ resumen.facturas }}
                </div>
            </div>
        </div>

        <!-- ── BAJAS EN PROCESO ─────────────────────────────────────────── -->
        <div
            v-if="voidedPendientes.length > 0"
            class="rounded-xs border-2 border-amber-500/30 bg-amber-500/5 p-3 shadow-xs"
        >
            <div class="mb-2 flex items-center gap-2">
                <Loader2 class="size-4 animate-spin text-amber-600" />
                <span
                    class="text-xs font-bold tracking-wider text-amber-700 uppercase dark:text-amber-400"
                >
                    Comunicaciones de Baja en proceso
                </span>
            </div>
            <div
                v-for="voided in voidedPendientes"
                :key="voided.id"
                class="flex flex-wrap items-center justify-between gap-2 border-t border-amber-500/15 py-1.5 first:border-t-0"
            >
                <div class="flex flex-wrap items-center gap-2.5">
                    <span class="font-mono text-xs font-bold text-foreground">{{
                        voided.identifier
                    }}</span>
                    <Badge
                        variant="outline"
                        class="border-amber-500/20 bg-amber-500/10 font-mono text-[10px] text-amber-700 dark:text-amber-400"
                    >
                        {{ voided.status }} &middot; {{ voided.attempts }}
                        intentos
                    </Badge>
                    <span class="font-mono text-[11px] text-muted-foreground">
                        {{ voided.comprobantes.join(', ') }}
                    </span>
                </div>
                <Button
                    size="sm"
                    variant="outline"
                    class="h-7 cursor-pointer rounded-xs px-2.5 text-xs font-bold"
                    :disabled="consultandoBajaId === voided.id"
                    @click="consultarBaja(voided.id)"
                >
                    <Loader2
                        v-if="consultandoBajaId === voided.id"
                        class="mr-1 size-3 animate-spin"
                    />
                    <RefreshCw v-else class="mr-1 size-3" />
                    Consultar estado
                </Button>
            </div>
        </div>

        <!-- ── FILTROS ──────────────────────────────────────────────────── -->
        <div class="flex flex-wrap items-center gap-2.5">
            <div class="relative max-w-sm min-w-[220px] flex-1">
                <Search
                    class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    v-model="search"
                    type="text"
                    placeholder="Buscar por N° comprobante, RUC, DNI o cliente..."
                    class="h-8 rounded-xs pl-8 text-xs"
                />
                <button
                    v-if="search"
                    type="button"
                    class="absolute top-1/2 right-2 -translate-y-1/2 cursor-pointer text-muted-foreground hover:text-foreground"
                    @click="search = ''"
                >
                    <X class="size-3.5" />
                </button>
            </div>

            <select
                v-model="filtroTipo"
                class="h-8 min-w-[130px] cursor-pointer rounded-xs border border-input bg-background px-2.5 text-xs font-medium shadow-2xs"
            >
                <option value="">Todos los tipos</option>
                <option value="03">Boleta</option>
                <option value="01">Factura</option>
                <option value="07">Nota de crédito</option>
                <option value="08">Nota de débito</option>
            </select>

            <select
                v-model="filtroEstado"
                class="h-8 min-w-[135px] cursor-pointer rounded-xs border border-input bg-background px-2.5 text-xs font-medium shadow-2xs"
            >
                <option value="">Todos los estados</option>
                <option value="aceptado">Aceptado</option>
                <option value="pendiente">Pendiente</option>
                <option value="rechazado">Rechazado</option>
                <option value="anulado">Anulado</option>
            </select>

            <div class="flex items-center gap-1.5">
                <Calendar class="size-3.5 text-muted-foreground" />
                <input
                    v-model="filtroFechaDesde"
                    type="date"
                    class="h-8 cursor-pointer rounded-xs border border-input bg-background px-2 text-xs shadow-2xs"
                />
                <span class="text-xs text-muted-foreground">—</span>
                <input
                    v-model="filtroFechaHasta"
                    type="date"
                    class="h-8 cursor-pointer rounded-xs border border-input bg-background px-2 text-xs shadow-2xs"
                />
            </div>
        </div>

        <!-- ── TABLA DE COMPROBANTES ────────────────────────────────────── -->
        <div
            class="overflow-x-auto rounded-xs border border-border bg-card shadow-xs"
        >
            <table class="w-full text-xs">
                <thead class="bg-muted/60">
                    <tr class="border-b border-border">
                        <th
                            class="px-3 py-2.5 text-left font-bold tracking-wider text-muted-foreground uppercase"
                        >
                            Comprobante
                        </th>
                        <th
                            class="px-3 py-2.5 text-left font-bold tracking-wider text-muted-foreground uppercase"
                        >
                            Tipo
                        </th>
                        <th
                            class="px-3 py-2.5 text-left font-bold tracking-wider text-muted-foreground uppercase"
                        >
                            Cliente
                        </th>
                        <th
                            class="px-3 py-2.5 text-right font-bold tracking-wider text-muted-foreground uppercase"
                        >
                            Total
                        </th>
                        <th
                            class="px-3 py-2.5 text-center font-bold tracking-wider text-muted-foreground uppercase"
                        >
                            Estado SUNAT
                        </th>
                        <th
                            class="px-3 py-2.5 text-left font-bold tracking-wider text-muted-foreground uppercase"
                        >
                            Fecha
                        </th>
                        <th
                            class="px-3 py-2.5 text-center font-bold tracking-wider text-muted-foreground uppercase"
                        >
                            Documentos
                        </th>
                        <th
                            class="px-3 py-2.5 text-center font-bold tracking-wider text-muted-foreground uppercase"
                        >
                            Acciones
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr
                        v-for="c in comprobantes.data"
                        :key="c.id"
                        class="transition-colors hover:bg-muted/30"
                    >
                        <td class="px-3 py-2.5">
                            <div class="flex flex-col">
                                <span
                                    class="font-mono font-bold text-foreground"
                                    >{{ c.numero }}</span
                                >
                                <div class="mt-0.5 flex items-center gap-1.5">
                                    <span
                                        class="text-[10px] font-medium text-muted-foreground uppercase"
                                    >
                                        {{
                                            c.metodo_emision === 'pse'
                                                ? 'PSE'
                                                : 'Cert.'
                                        }}
                                    </span>
                                    <span
                                        v-if="c.entorno !== 'produccion'"
                                        class="rounded-xs bg-amber-500/15 px-1 text-[9px] font-bold text-amber-700 uppercase dark:text-amber-400"
                                    >
                                        Beta
                                    </span>
                                </div>
                            </div>
                        </td>
                        <td class="px-3 py-2.5">
                            <Badge
                                variant="outline"
                                class="inline-flex items-center gap-1 rounded-xs text-[10px] font-bold"
                                :class="
                                    c.tipo_documento === '01'
                                        ? 'border-purple-500/30 bg-purple-500/15 text-purple-700 dark:text-purple-300'
                                        : 'border-sky-500/30 bg-sky-500/15 text-sky-700 dark:text-sky-300'
                                "
                            >
                                <FileText
                                    v-if="c.tipo_documento === '01'"
                                    class="size-3"
                                />
                                <Receipt v-else class="size-3" />
                                {{ c.tipo_label }}
                            </Badge>
                            <span
                                v-if="c.modifica"
                                class="mt-0.5 block font-mono text-[10px] text-muted-foreground"
                            >
                                de {{ c.modifica }}
                            </span>
                        </td>
                        <td class="px-3 py-2.5">
                            <div class="flex flex-col">
                                <span
                                    class="max-w-[240px] truncate font-semibold text-foreground"
                                    :title="c.cliente_nombre"
                                >
                                    {{ c.cliente_nombre }}
                                </span>
                                <span
                                    class="font-mono text-[10px] text-muted-foreground"
                                >
                                    {{ c.cliente_numero_documento }}
                                </span>
                            </div>
                        </td>
                        <td class="px-3 py-2.5 text-right">
                            <span class="font-mono font-bold text-foreground">
                                {{ formatMoney(c.mto_imp_venta, c.moneda) }}
                            </span>
                        </td>
                        <td class="px-3 py-2.5 text-center">
                            <button
                                type="button"
                                :class="getEstadoBadge(c).class"
                                class="inline-flex cursor-pointer items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-semibold shadow-2xs transition-opacity hover:opacity-85"
                                title="Clic para ver respuesta detallada de SUNAT"
                                @click="abrirModalCdr(c)"
                            >
                                <component
                                    :is="getEstadoBadge(c).icon"
                                    class="size-3.5"
                                    :class="
                                        getEstadoBadge(c).spin
                                            ? 'animate-spin'
                                            : ''
                                    "
                                />
                                {{ getEstadoBadge(c).label }}
                            </button>
                        </td>
                        <td class="px-3 py-2.5 text-muted-foreground">
                            {{ formatDateTime(c.fecha_emision) }}
                        </td>

                        <!-- Documentos: PDF, XML y CDR con SVGs -->
                        <td class="px-3 py-2.5 text-center">
                            <div class="flex items-center justify-center gap-2">
                                <a
                                    :href="`/facturacion/comprobantes/${c.id}/pdf`"
                                    target="_blank"
                                    title="Ver / Descargar PDF (A4)"
                                    class="shrink-0 transition-transform hover:scale-110"
                                >
                                    <img
                                        src="/pdf.svg"
                                        alt="PDF"
                                        class="size-5 object-contain"
                                    />
                                </a>

                                <a
                                    v-if="c.tiene_xml"
                                    :href="`/facturacion/comprobantes/${c.id}/xml`"
                                    target="_blank"
                                    download
                                    title="Descargar XML"
                                    class="shrink-0 transition-transform hover:scale-110"
                                >
                                    <img
                                        src="/xml_cpe.svg"
                                        alt="XML"
                                        class="size-5 object-contain"
                                    />
                                </a>
                                <span
                                    v-else
                                    class="shrink-0 text-[10px] text-muted-foreground/30"
                                    title="XML no disponible"
                                    >—</span
                                >

                                <a
                                    v-if="c.tiene_cdr"
                                    :href="`/facturacion/comprobantes/${c.id}/cdr`"
                                    target="_blank"
                                    download
                                    title="Descargar CDR"
                                    class="shrink-0 transition-transform hover:scale-110"
                                >
                                    <img
                                        src="/cdr.svg"
                                        alt="CDR"
                                        class="size-5 object-contain"
                                    />
                                </a>
                                <span
                                    v-else
                                    class="shrink-0 text-[10px] text-muted-foreground/30"
                                    title="CDR no disponible"
                                    >—</span
                                >
                            </div>
                        </td>

                        <!-- Acciones -->
                        <td class="px-3 py-2.5 text-center">
                            <DropdownMenu>
                                <DropdownMenuTrigger as-child>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        class="h-7 cursor-pointer gap-1.5 rounded-xs px-2.5 text-xs font-medium hover:bg-muted"
                                    >
                                        Acciones
                                        <ChevronDown
                                            class="size-3 opacity-60"
                                        />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end" class="w-48">
                                    <DropdownMenuItem as-child>
                                        <a
                                            :href="`/facturacion/comprobantes/${c.id}/pdf`"
                                            target="_blank"
                                            class="flex w-full cursor-pointer items-center gap-2"
                                        >
                                            <FileText
                                                class="size-4 text-red-600"
                                            />
                                            <span>Ver PDF (A4)</span>
                                        </a>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem as-child>
                                        <a
                                            :href="`/facturacion/comprobantes/${c.id}/pdf?formato=ticket`"
                                            target="_blank"
                                            class="flex w-full cursor-pointer items-center gap-2"
                                        >
                                            <Printer
                                                class="size-4 text-slate-600 dark:text-slate-300"
                                            />
                                            <span>Imprimir Ticket 80mm</span>
                                        </a>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        class="cursor-pointer gap-2"
                                        @click="abrirModalCdr(c)"
                                    >
                                        <CheckCircle2
                                            class="size-4 text-emerald-600"
                                        />
                                        <span>Respuesta SUNAT</span>
                                    </DropdownMenuItem>

                                    <DropdownMenuItem
                                        v-if="c.estado === 'pendiente'"
                                        class="cursor-pointer gap-2 text-amber-600 dark:text-amber-400"
                                        :disabled="reintentandoId === c.id"
                                        @click="reintentarEnvio(c)"
                                    >
                                        <Loader2
                                            v-if="reintentandoId === c.id"
                                            class="size-4 animate-spin"
                                        />
                                        <Send v-else class="size-4" />
                                        <span>Reintentar envío</span>
                                    </DropdownMenuItem>

                                    <DropdownMenuItem
                                        v-if="
                                            c.baja &&
                                            (c.baja.status === 'pending' ||
                                                c.baja.status === 'processing')
                                        "
                                        class="cursor-pointer gap-2 text-amber-600 dark:text-amber-400"
                                        :disabled="
                                            consultandoBajaId === c.baja.id
                                        "
                                        @click="consultarBaja(c.baja.id)"
                                    >
                                        <RefreshCw class="size-4" />
                                        <span>Consultar baja</span>
                                    </DropdownMenuItem>

                                    <template v-if="c.admite_notas">
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem as-child>
                                            <Link
                                                :href="`/facturacion/notas?comprobante=${c.id}&tipo=07`"
                                                class="cursor-pointer gap-2"
                                            >
                                                <FileMinus2 class="size-4" />
                                                <span>Nota de crédito</span>
                                            </Link>
                                        </DropdownMenuItem>
                                        <DropdownMenuItem as-child>
                                            <Link
                                                :href="`/facturacion/notas?comprobante=${c.id}&tipo=08`"
                                                class="cursor-pointer gap-2"
                                            >
                                                <FilePlus2 class="size-4" />
                                                <span>Nota de débito</span>
                                            </Link>
                                        </DropdownMenuItem>
                                    </template>

                                    <DropdownMenuSeparator
                                        v-if="puedeAnular(c)"
                                    />
                                    <DropdownMenuItem
                                        v-if="puedeAnular(c)"
                                        class="cursor-pointer gap-2 text-red-600 focus:text-red-600 dark:text-red-400"
                                        @click="abrirModalAnular(c)"
                                    >
                                        <Ban class="size-4" />
                                        <span>Anular comprobante</span>
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </td>
                    </tr>

                    <tr v-if="comprobantes.data.length === 0">
                        <td colspan="8" class="px-4 py-12 text-center">
                            <div class="flex flex-col items-center gap-2">
                                <FileX
                                    class="size-10 text-muted-foreground/40"
                                />
                                <span
                                    class="text-sm font-medium text-muted-foreground"
                                >
                                    No se encontraron comprobantes electrónicos
                                </span>
                                <span class="text-xs text-muted-foreground/70">
                                    Ajusta los filtros o el rango de fechas para
                                    ver resultados.
                                </span>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- ── PAGINACIÓN ───────────────────────────────────────────────── -->
        <div
            v-if="comprobantes.last_page > 1"
            class="flex items-center justify-between pt-1"
        >
            <span class="text-xs font-medium text-muted-foreground">
                Página {{ comprobantes.current_page }} de
                {{ comprobantes.last_page }} &middot;
                {{ comprobantes.total }} registros
            </span>
            <div class="flex items-center gap-1">
                <template v-for="link in comprobantes.links" :key="link.label">
                    <button
                        v-if="link.url"
                        type="button"
                        class="cursor-pointer rounded-xs px-2.5 py-1 text-xs font-bold transition-colors"
                        :class="
                            link.active
                                ? 'bg-primary text-primary-foreground shadow-xs'
                                : 'bg-muted text-muted-foreground hover:text-foreground'
                        "
                        @click="
                            router.get(
                                link.url!,
                                {},
                                { preserveState: true, preserveScroll: true },
                            )
                        "
                        v-html="link.label"
                    />
                    <span
                        v-else
                        class="px-2 py-1 text-xs text-muted-foreground/50"
                        v-html="link.label"
                    />
                </template>
            </div>
        </div>

        <!-- ── MODAL RESPUESTA SUNAT / CDR ──────────────────────────────── -->
        <Dialog v-model:open="showModalCdr">
            <DialogContent v-if="comprobanteCdr" class="rounded-xs sm:max-w-md">
                <DialogHeader>
                    <DialogTitle class="flex items-center gap-2">
                        <FileText class="size-5 text-primary" />
                        Respuesta SUNAT / CDR
                    </DialogTitle>
                    <DialogDescription>
                        Detalle de envío para
                        <strong
                            >{{ comprobanteCdr.tipo_label }}
                            {{ comprobanteCdr.numero }}</strong
                        >.
                    </DialogDescription>
                </DialogHeader>

                <div class="space-y-3 py-1 text-xs">
                    <div
                        class="flex items-center justify-between rounded-xs border bg-muted/30 p-3"
                    >
                        <span class="font-medium text-muted-foreground"
                            >Estado</span
                        >
                        <span
                            :class="getEstadoBadge(comprobanteCdr).class"
                            class="inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-semibold"
                        >
                            <component
                                :is="getEstadoBadge(comprobanteCdr).icon"
                                class="size-3.5"
                            />
                            {{ getEstadoBadge(comprobanteCdr).label }}
                        </span>
                    </div>

                    <div
                        v-if="
                            comprobanteCdr.sunat_codigo ||
                            comprobanteCdr.sunat_mensaje
                        "
                        class="space-y-1.5 rounded-xs border p-3"
                        :class="
                            comprobanteCdr.estado === 'aceptado'
                                ? 'border-emerald-200 bg-emerald-50/50 dark:border-emerald-800 dark:bg-emerald-950/20'
                                : 'border-border bg-muted/20'
                        "
                    >
                        <div
                            v-if="comprobanteCdr.sunat_codigo"
                            class="font-mono font-bold text-foreground"
                        >
                            Código: {{ comprobanteCdr.sunat_codigo }}
                        </div>
                        <p
                            v-if="comprobanteCdr.sunat_mensaje"
                            class="leading-relaxed text-foreground"
                        >
                            {{ comprobanteCdr.sunat_mensaje }}
                        </p>
                        <ul
                            v-if="comprobanteCdr.sunat_notas.length > 0"
                            class="mt-1 list-disc space-y-0.5 pl-4 text-[11px] text-muted-foreground"
                        >
                            <li
                                v-for="(
                                    nota, idx
                                ) in comprobanteCdr.sunat_notas"
                                :key="idx"
                            >
                                {{ nota }}
                            </li>
                        </ul>
                    </div>

                    <div
                        v-if="comprobanteCdr.baja"
                        class="space-y-1 rounded-xs border border-amber-300/60 bg-amber-50/40 p-3 dark:border-amber-800 dark:bg-amber-950/20"
                    >
                        <div class="font-bold text-foreground">
                            Comunicación de Baja:
                            <span class="font-mono">{{
                                comprobanteCdr.baja.identifier
                            }}</span>
                        </div>
                        <p class="text-muted-foreground">
                            Motivo: {{ comprobanteCdr.baja.motivo }}
                        </p>
                        <p
                            v-if="comprobanteCdr.baja.ticket_sunat"
                            class="font-mono text-[11px] text-muted-foreground"
                        >
                            Ticket: {{ comprobanteCdr.baja.ticket_sunat }}
                        </p>
                        <p
                            v-if="comprobanteCdr.baja.error_message"
                            class="font-semibold text-destructive"
                        >
                            {{ comprobanteCdr.baja.error_message }}
                        </p>
                    </div>

                    <div
                        v-if="comprobanteCdr.hash"
                        class="rounded-xs border border-dashed p-2 font-mono text-[10px] break-all text-muted-foreground"
                    >
                        Hash: {{ comprobanteCdr.hash }}
                    </div>
                </div>

                <DialogFooter>
                    <Button
                        variant="outline"
                        size="sm"
                        class="cursor-pointer rounded-xs"
                        @click="showModalCdr = false"
                    >
                        Cerrar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- ── MODAL ANULAR COMPROBANTE ─────────────────────────────────── -->
        <ModalAnularComprobante
            v-model:open="showModalAnular"
            :comprobante="comprobanteAnular"
            @anulado="recargar"
        />
    </div>
</template>
