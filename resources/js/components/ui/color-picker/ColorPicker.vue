<script setup lang="ts">
import { Pipette, ArrowUpDown } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

const props = withDefaults(
    defineProps<{
        modelValue?: string;
    }>(),
    {
        modelValue: '#dc2626',
    }
);

const emit = defineEmits<{
    (e: 'update:modelValue', value: string): void;
    (e: 'change', value: string): void;
}>();

// ── CONVERSIÓN DE COLORES (HSV, RGB, HEX) ──────────────────────────────────
function hsvToRgb(h: number, s: number, v: number): [number, number, number] {
    const sat = s / 100;
    const val = v / 100;
    const c = val * sat;
    const x = c * (1 - Math.abs(((h / 60) % 2) - 1));
    const m = val - c;
    let r = 0, g = 0, b = 0;

    if (0 <= h && h < 60) { r = c; g = x; b = 0; }
    else if (60 <= h && h < 120) { r = x; g = c; b = 0; }
    else if (120 <= h && h < 180) { r = 0; g = c; b = x; }
    else if (180 <= h && h < 240) { r = 0; g = x; b = c; }
    else if (240 <= h && h < 300) { r = x; g = 0; b = c; }
    else if (300 <= h && h <= 360) { r = c; g = 0; b = x; }

    return [
        Math.round((r + m) * 255),
        Math.round((g + m) * 255),
        Math.round((b + m) * 255),
    ];
}

function rgbToHex(r: number, g: number, b: number): string {
    const toHex = (n: number) => Math.max(0, Math.min(255, Math.round(n))).toString(16).padStart(2, '0');
    return `#${toHex(r)}${toHex(g)}${toHex(b)}`.toLowerCase();
}

function hexToRgb(hex: string): [number, number, number] {
    const clean = hex.replace('#', '').trim();
    if (clean.length === 3) {
        return [
            parseInt(clean[0] + clean[0], 16) || 0,
            parseInt(clean[1] + clean[1], 16) || 0,
            parseInt(clean[2] + clean[2], 16) || 0,
        ];
    }
    return [
        parseInt(clean.substring(0, 2), 16) || 0,
        parseInt(clean.substring(2, 4), 16) || 0,
        parseInt(clean.substring(4, 6), 16) || 0,
    ];
}

function rgbToHsv(r: number, g: number, b: number): [number, number, number] {
    const red = r / 255;
    const green = g / 255;
    const blue = b / 255;
    const max = Math.max(red, green, blue);
    const min = Math.min(red, green, blue);
    const delta = max - min;
    let h = 0;
    const s = max === 0 ? 0 : delta / max;
    const v = max;

    if (delta !== 0) {
        if (max === red) {
            h = ((green - blue) / delta) % 6;
        } else if (max === green) {
            h = (blue - red) / delta + 2;
        } else {
            h = (red - green) / delta + 4;
        }
        h = Math.round(h * 60);
        if (h < 0) h += 360;
    }

    return [h, Math.round(s * 100), Math.round(v * 100)];
}

// ── ESTADO INTERNO ──────────────────────────────────────────────────────────
const hue = ref(0); // 0 - 360
const sat = ref(100); // 0 - 100
const val = ref(100); // 0 - 100

// Modo de visualización de valores ('rgb' | 'hex')
const colorMode = ref<'rgb' | 'hex'>('rgb');

function syncFromHex(hexString: string) {
    if (!hexString || !/^#[0-9A-Fa-f]{3,6}$/.test(hexString)) return;
    const [r, g, b] = hexToRgb(hexString);
    const [h, s, v] = rgbToHsv(r, g, b);
    hue.value = h;
    sat.value = s;
    val.value = v;
}

const currentRgb = computed<[number, number, number]>(() => {
    return hsvToRgb(hue.value, sat.value, val.value);
});

const currentHex = computed<string>(() => {
    const [r, g, b] = currentRgb.value;
    return rgbToHex(r, g, b);
});

// Después de currentHex: el watch es inmediato y lo lee al montarse.
watch(
    () => props.modelValue,
    (newHex) => {
        if (newHex && newHex !== currentHex.value) {
            syncFromHex(newHex);
        }
    },
    { immediate: true }
);

const hueColorHex = computed<string>(() => {
    const [r, g, b] = hsvToRgb(hue.value, 100, 100);
    return rgbToHex(r, g, b);
});

function emitChange() {
    emit('update:modelValue', currentHex.value);
    emit('change', currentHex.value);
}

// ── DRAG INTERACTIVO: ÁREA 2D (SATURACIÓN Y BRILLO) ────────────────────────
const satValBoxRef = ref<HTMLDivElement | null>(null);
const isDraggingSatVal = ref(false);

function updateSatValFromEvent(e: MouseEvent | TouchEvent) {
    if (!satValBoxRef.value) return;
    const rect = satValBoxRef.value.getBoundingClientRect();
    const clientX = 'touches' in e ? e.touches[0].clientX : e.clientX;
    const clientY = 'touches' in e ? e.touches[0].clientY : e.clientY;

    const x = Math.max(0, Math.min(rect.width, clientX - rect.left));
    const y = Math.max(0, Math.min(rect.height, clientY - rect.top));

    sat.value = Math.round((x / rect.width) * 100);
    val.value = Math.round((1 - y / rect.height) * 100);

    emitChange();
}

function onSatValPointerDown(e: MouseEvent | TouchEvent) {
    isDraggingSatVal.value = true;
    updateSatValFromEvent(e);
    window.addEventListener('mousemove', onSatValPointerMove);
    window.addEventListener('mouseup', onSatValPointerUp);
    window.addEventListener('touchmove', onSatValPointerMove);
    window.addEventListener('touchend', onSatValPointerUp);
}

function onSatValPointerMove(e: MouseEvent | TouchEvent) {
    if (!isDraggingSatVal.value) return;
    updateSatValFromEvent(e);
}

function onSatValPointerUp() {
    isDraggingSatVal.value = false;
    window.removeEventListener('mousemove', onSatValPointerMove);
    window.removeEventListener('mouseup', onSatValPointerUp);
    window.removeEventListener('touchmove', onSatValPointerMove);
    window.removeEventListener('touchend', onSatValPointerUp);
}

// ── DRAG INTERACTIVO: BARRA DE TONO (HUE SLIDER) ───────────────────────────
const hueBarRef = ref<HTMLDivElement | null>(null);
const isDraggingHue = ref(false);

function updateHueFromEvent(e: MouseEvent | TouchEvent) {
    if (!hueBarRef.value) return;
    const rect = hueBarRef.value.getBoundingClientRect();
    const clientX = 'touches' in e ? e.touches[0].clientX : e.clientX;

    const x = Math.max(0, Math.min(rect.width, clientX - rect.left));
    hue.value = Math.round((x / rect.width) * 360);
    if (hue.value >= 360) hue.value = 0;

    emitChange();
}

function onHuePointerDown(e: MouseEvent | TouchEvent) {
    isDraggingHue.value = true;
    updateHueFromEvent(e);
    window.addEventListener('mousemove', onHuePointerMove);
    window.addEventListener('mouseup', onHuePointerUp);
    window.addEventListener('touchmove', onHuePointerMove);
    window.addEventListener('touchend', onHuePointerUp);
}

function onHuePointerMove(e: MouseEvent | TouchEvent) {
    if (!isDraggingHue.value) return;
    updateHueFromEvent(e);
}

function onHuePointerUp() {
    isDraggingHue.value = false;
    window.removeEventListener('mousemove', onHuePointerMove);
    window.removeEventListener('mouseup', onHuePointerUp);
    window.removeEventListener('touchmove', onHuePointerMove);
    window.removeEventListener('touchend', onHuePointerUp);
}

// ── EDICIÓN DIRECTA DE INPUTS (RGB & HEX) ──────────────────────────────────
function onRChange(e: Event) {
    const rVal = Math.max(0, Math.min(255, Number((e.target as HTMLInputElement).value) || 0));
    const [, g, b] = currentRgb.value;
    syncFromHex(rgbToHex(rVal, g, b));
    emitChange();
}

function onGChange(e: Event) {
    const gVal = Math.max(0, Math.min(255, Number((e.target as HTMLInputElement).value) || 0));
    const [r, , b] = currentRgb.value;
    syncFromHex(rgbToHex(r, gVal, b));
    emitChange();
}

function onBChange(e: Event) {
    const bVal = Math.max(0, Math.min(255, Number((e.target as HTMLInputElement).value) || 0));
    const [r, g] = currentRgb.value;
    syncFromHex(rgbToHex(r, g, bVal));
    emitChange();
}

function onHexInput(e: Event) {
    let valStr = (e.target as HTMLInputElement).value.trim();
    if (!valStr.startsWith('#')) valStr = `#${valStr}`;
    if (/^#[0-9A-Fa-f]{6}$/.test(valStr)) {
        syncFromHex(valStr);
        emitChange();
    }
}

// ── CUENTAGOTAS / EYEDROPPER ───────────────────────────────────────────────
const hasEyeDropper = typeof window !== 'undefined' && 'EyeDropper' in window;

async function openEyeDropper() {
    if (!hasEyeDropper) return;
    try {
        const eyeDropper = new (window as any).EyeDropper();
        const result = await eyeDropper.open();
        if (result?.sRGBHex) {
            syncFromHex(result.sRGBHex);
            emitChange();
        }
    } catch {
        // Usuario canceló el cuentagotas con Escape
    }
}

onBeforeUnmount(() => {
    window.removeEventListener('mousemove', onSatValPointerMove);
    window.removeEventListener('mouseup', onSatValPointerUp);
    window.removeEventListener('touchmove', onSatValPointerMove);
    window.removeEventListener('touchend', onSatValPointerUp);
    window.removeEventListener('mousemove', onHuePointerMove);
    window.removeEventListener('mouseup', onHuePointerUp);
    window.removeEventListener('touchmove', onHuePointerMove);
    window.removeEventListener('touchend', onHuePointerUp);
});
</script>

<template>
    <div class="w-full max-w-[320px] rounded-xs border border-border bg-card p-3 shadow-md select-none text-foreground">
        <!-- 1. Cuadro 2D de Saturación y Brillo -->
        <div
            ref="satValBoxRef"
            class="relative h-44 w-full cursor-crosshair rounded-xs overflow-hidden border border-black/10 shadow-inner"
            :style="{
                backgroundColor: hueColorHex,
                backgroundImage: 'linear-gradient(to top, #000 0%, transparent 100%), linear-gradient(to right, #fff 0%, transparent 100%)',
            }"
            @mousedown="onSatValPointerDown"
            @touchstart.passive="onSatValPointerDown"
        >
            <!-- Cursor de selección 2D -->
            <div
                class="pointer-events-none absolute size-4 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white shadow-[0_0_0_1px_rgba(0,0,0,0.6)]"
                :style="{
                    left: `${sat}%`,
                    top: `${100 - val}%`,
                    backgroundColor: currentHex,
                }"
            />
        </div>

        <!-- 2. Barra de Herramientas: Cuentagotas + Preview + Barra de Hue -->
        <div class="flex items-center gap-2.5 pt-3">
            <!-- Botón Cuentagotas (Eyedropper) -->
            <button
                v-if="hasEyeDropper"
                type="button"
                class="flex size-7 items-center justify-center rounded-xs border border-border bg-muted/40 hover:bg-muted text-foreground transition cursor-pointer shrink-0"
                title="Cuentagotas: Tomar color de cualquier parte de la pantalla"
                @click="openEyeDropper"
            >
                <Pipette class="size-3.5" />
            </button>

            <!-- Muestra Circular del Color Seleccionado -->
            <div
                class="size-6 rounded-full border border-black/20 shrink-0 shadow-xs"
                :style="{ backgroundColor: currentHex }"
                title="Color actual"
            />

            <!-- Barra Deslizadora de Tono (Rainbow Hue Bar) -->
            <div
                ref="hueBarRef"
                class="relative h-3.5 flex-1 cursor-pointer rounded-xs border border-black/10 overflow-hidden"
                style="background: linear-gradient(to right, #ff0000 0%, #ffff00 17%, #00ff00 33%, #00ffff 50%, #0000ff 67%, #ff00ff 83%, #ff0000 100%);"
                @mousedown="onHuePointerDown"
                @touchstart.passive="onHuePointerDown"
            >
                <!-- Cursor de Hue -->
                <div
                    class="pointer-events-none absolute top-0 bottom-0 w-3 -translate-x-1/2 rounded-xs border-2 border-white shadow-[0_0_0_1px_rgba(0,0,0,0.5)]"
                    :style="{
                        left: `${(hue / 360) * 100}%`,
                        backgroundColor: hueColorHex,
                    }"
                />
            </div>
        </div>

        <!-- 3. Entradas Numéricas (RGB o HEX con toggle) -->
        <div class="pt-3 border-t border-border/60 mt-3">
            <div v-if="colorMode === 'rgb'" class="flex items-center gap-1.5 text-center">
                <!-- R -->
                <div class="flex-1 space-y-0.5">
                    <input
                        type="number"
                        min="0"
                        max="255"
                        :value="currentRgb[0]"
                        @input="onRChange"
                        class="w-full rounded-xs border border-input bg-background py-1 text-center font-mono text-xs font-bold text-foreground focus:ring-1 focus:ring-primary focus:outline-none"
                    />
                    <span class="block text-[10px] font-bold text-muted-foreground">R</span>
                </div>

                <!-- G -->
                <div class="flex-1 space-y-0.5">
                    <input
                        type="number"
                        min="0"
                        max="255"
                        :value="currentRgb[1]"
                        @input="onGChange"
                        class="w-full rounded-xs border border-input bg-background py-1 text-center font-mono text-xs font-bold text-foreground focus:ring-1 focus:ring-primary focus:outline-none"
                    />
                    <span class="block text-[10px] font-bold text-muted-foreground">G</span>
                </div>

                <!-- B -->
                <div class="flex-1 space-y-0.5">
                    <input
                        type="number"
                        min="0"
                        max="255"
                        :value="currentRgb[2]"
                        @input="onBChange"
                        class="w-full rounded-xs border border-input bg-background py-1 text-center font-mono text-xs font-bold text-foreground focus:ring-1 focus:ring-primary focus:outline-none"
                    />
                    <span class="block text-[10px] font-bold text-muted-foreground">B</span>
                </div>

                <!-- Botón Alternar a HEX -->
                <button
                    type="button"
                    class="size-6 mb-4 flex items-center justify-center rounded-xs text-muted-foreground hover:text-foreground cursor-pointer transition shrink-0"
                    title="Cambiar a formato HEX"
                    @click="colorMode = 'hex'"
                >
                    <ArrowUpDown class="size-3" />
                </button>
            </div>

            <div v-else class="flex items-center gap-1.5">
                <div class="flex-1 space-y-0.5">
                    <input
                        type="text"
                        maxlength="7"
                        :value="currentHex"
                        @input="onHexInput"
                        class="w-full rounded-xs border border-input bg-background py-1 px-2 text-center font-mono text-xs font-bold uppercase text-foreground focus:ring-1 focus:ring-primary focus:outline-none"
                    />
                    <span class="block text-[10px] font-bold text-muted-foreground text-center">HEX</span>
                </div>

                <!-- Botón Alternar a RGB -->
                <button
                    type="button"
                    class="size-6 mb-4 flex items-center justify-center rounded-xs text-muted-foreground hover:text-foreground cursor-pointer transition shrink-0"
                    title="Cambiar a formato RGB"
                    @click="colorMode = 'rgb'"
                >
                    <ArrowUpDown class="size-3" />
                </button>
            </div>
        </div>
    </div>
</template>
