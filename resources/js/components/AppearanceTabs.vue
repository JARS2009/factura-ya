<script setup lang="ts">
import {
    Check,
    CheckCircle2,
    Monitor,
    Moon,
    Palette,
    RotateCcw,
    Sun,
} from '@lucide/vue';
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { ColorPicker } from '@/components/ui/color-picker';
import {
    DEFAULT_PRIMARY_COLOR,
    useAppearance,
} from '@/composables/useAppearance';

const {
    appearance,
    primaryColor,
    customBaseTheme,
    updateAppearance,
    updateCustomBaseTheme,
    updatePrimaryColor,
    resetPrimaryColor,
} = useAppearance();

const tabs = [
    { value: 'light', Icon: Sun, label: 'Claro' },
    { value: 'dark', Icon: Moon, label: 'Oscuro' },
    { value: 'system', Icon: Monitor, label: 'Sistema' },
    { value: 'custom', Icon: Palette, label: 'Personalizado' },
] as const;

const baseThemeOptions = [
    { value: 'light', Icon: Sun, label: 'Modo Claro' },
    { value: 'dark', Icon: Moon, label: 'Modo Oscuro' },
    { value: 'system', Icon: Monitor, label: 'Sistema' },
] as const;

// Estado local para el picker de color
const tempColor = ref(primaryColor.value || DEFAULT_PRIMARY_COLOR);
const guardadoExitoso = ref(false);

watch(
    () => primaryColor.value,
    (newColor) => {
        if (newColor) {
            tempColor.value = newColor;
        }
    },
);

// Paletas recomendadas
const presets = [
    { name: 'Rojo Rubí', hex: '#dc2626', desc: 'Color por defecto' },
    { name: 'Naranja', hex: '#ea580c', desc: 'Cálido y enérgico' },
    { name: 'Café', hex: '#78350f', desc: 'Tono tostado' },
    { name: 'Verde Esmeralda', hex: '#059669', desc: 'Fresco y claro' },
    { name: 'Azul Zafiro', hex: '#2563eb', desc: 'Corporativo' },
    { name: 'Violeta', hex: '#7c3aed', desc: 'Moderno' },
    { name: 'Mostaza', hex: '#d97706', desc: 'Dorado cálido' },
    { name: 'Carbón', hex: '#18181b', desc: 'Minimalismo sobrio' },
];

function seleccionarPreset(hex: string) {
    tempColor.value = hex;
    updatePrimaryColor(hex);
    guardadoExitoso.value = true;
    setTimeout(() => {
        guardadoExitoso.value = false;
    }, 2500);
}

function onColorPickerChange(newHex: string) {
    tempColor.value = newHex;
    updatePrimaryColor(newHex);
}

function guardarColor() {
    updatePrimaryColor(tempColor.value);
    guardadoExitoso.value = true;
    setTimeout(() => {
        guardadoExitoso.value = false;
    }, 2500);
}

function restablecer() {
    resetPrimaryColor();
    tempColor.value = DEFAULT_PRIMARY_COLOR;
    guardadoExitoso.value = true;
    setTimeout(() => {
        guardadoExitoso.value = false;
    }, 2500);
}
</script>

<template>
    <div class="w-full space-y-6">
        <!-- Selector de Modo de Apariencia (4 pestañas) -->
        <div
            class="inline-flex flex-wrap gap-1 rounded-xs border border-border bg-neutral-100 p-1 shadow-2xs dark:bg-neutral-800"
        >
            <button
                v-for="{ value, Icon, label } in tabs"
                :key="value"
                @click="updateAppearance(value)"
                :class="[
                    'flex cursor-pointer items-center gap-2 rounded-xs px-4 py-2 text-xs font-bold tracking-wider uppercase transition-all',
                    appearance === value
                        ? 'bg-card text-foreground shadow-xs'
                        : 'text-muted-foreground hover:bg-neutral-200/60 hover:text-foreground dark:hover:bg-neutral-700/60',
                ]"
            >
                <component :is="Icon" class="size-4" />
                <span>{{ label }}</span>
            </button>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             SECCIÓN DE PERSONALIZACIÓN COMPLETA (Responsiva y con Modo Oscuro)
        ══════════════════════════════════════════════════════════════════ -->
        <div
            v-if="appearance === 'custom'"
            class="w-full animate-in space-y-6 rounded-xs border border-border/80 bg-card p-4 shadow-xs duration-200 fade-in-50 sm:p-6"
        >
            <!-- Cabecera y Estado de Guardado -->
            <div
                class="flex flex-col justify-between gap-3 border-b border-border/60 pb-4 sm:flex-row sm:items-center"
            >
                <div class="space-y-1">
                    <div class="flex items-center gap-2">
                        <Palette class="size-5 text-primary" />
                        <h2
                            class="text-base font-bold tracking-tight text-foreground uppercase"
                        >
                            Personalización Global de Apariencia y Color
                        </h2>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Configura el modo base (claro/oscuro) y personaliza el
                        color de marca para botones, badges, hover del menú y
                        acentos en todo el proyecto.
                    </p>
                </div>

                <!-- Notificación de guardado exitoso -->
                <div
                    v-if="guardadoExitoso"
                    class="inline-flex shrink-0 items-center gap-1.5 rounded-xs border border-emerald-500/20 bg-emerald-500/10 px-3 py-1.5 text-xs font-bold text-emerald-600 dark:text-emerald-400"
                >
                    <CheckCircle2 class="size-4" />
                    <span>¡Configuración aplicada a todo el proyecto!</span>
                </div>
            </div>

            <!-- Paso 1: Selector de Modo de Fondo Base (Soporte Modo Oscuro + Color) -->
            <div class="space-y-2">
                <label
                    class="block text-xs font-bold tracking-wider text-foreground uppercase"
                >
                    1. Modo de Fondo Base (Claro / Oscuro)
                </label>
                <p class="text-xs text-muted-foreground">
                    Puedes combinar tu color personalizado tanto con interfaz
                    clara como con modo oscuro.
                </p>

                <div class="flex flex-wrap gap-2 pt-1">
                    <button
                        v-for="{ value, Icon, label } in baseThemeOptions"
                        :key="value"
                        type="button"
                        @click="updateCustomBaseTheme(value)"
                        :class="[
                            'flex cursor-pointer items-center gap-2 rounded-xs border px-4 py-2 text-xs font-bold tracking-wider uppercase transition-all',
                            customBaseTheme === value
                                ? 'border-primary bg-primary/10 text-primary ring-1 ring-primary'
                                : 'border-border bg-background text-muted-foreground hover:bg-muted hover:text-foreground',
                        ]"
                    >
                        <component :is="Icon" class="size-4" />
                        <span>{{ label }}</span>
                        <Check
                            v-if="customBaseTheme === value"
                            class="ml-1 size-3.5 stroke-[3]"
                        />
                    </button>
                </div>
            </div>

            <!-- Paso 2: Selector Visual de Color y Vista Previa -->
            <div class="space-y-3 pt-2">
                <label
                    class="block text-xs font-bold tracking-wider text-foreground uppercase"
                >
                    2. Elegir Tonalidad de Color Principal
                </label>

                <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-12">
                    <!-- Selector de Color Visual Interactivo (Canvas 2D + Hue Slider + RGB/HEX) -->
                    <div
                        class="flex flex-col items-center space-y-4 sm:items-start lg:col-span-6"
                    >
                        <ColorPicker
                            :model-value="tempColor"
                            @update:model-value="onColorPickerChange"
                        />

                        <!-- Botones de Acción de Guardar / Restablecer -->
                        <div
                            class="flex w-full max-w-[320px] flex-wrap items-center gap-2 pt-1"
                        >
                            <Button
                                type="button"
                                class="flex-1 cursor-pointer gap-1.5 rounded-xs bg-primary text-xs font-bold text-primary-foreground shadow-xs hover:bg-primary/90"
                                @click="guardarColor"
                            >
                                <Check class="size-4" />
                                <span>Guardar Color</span>
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                class="cursor-pointer gap-1.5 rounded-xs text-xs text-muted-foreground hover:text-foreground"
                                @click="restablecer"
                                title="Restablecer al rojo rubí predeterminado"
                            >
                                <RotateCcw class="size-3.5" />
                                <span>Restablecer</span>
                            </Button>
                        </div>
                    </div>

                    <!-- Vista Previa en Vivo de Componentes del Sistema -->
                    <div
                        class="space-y-4 rounded-xs border border-border/80 bg-muted/20 p-4 lg:col-span-6"
                    >
                        <p
                            class="border-b border-border/60 pb-2 text-xs font-bold tracking-wider text-foreground uppercase"
                        >
                            Vista Previa en Tiempo Real
                        </p>

                        <div class="space-y-3 pt-1">
                            <!-- Ejemplo de Botón Principal -->
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <span
                                    class="text-xs font-medium text-muted-foreground"
                                    >Botón Principal:</span
                                >
                                <Button
                                    class="pointer-events-none rounded-xs bg-primary px-4 py-2 text-xs font-bold text-primary-foreground shadow-xs hover:bg-primary/90"
                                >
                                    + Nueva Factura
                                </Button>
                            </div>

                            <!-- Ejemplo de Hover en Menú Sidebar -->
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <span
                                    class="text-xs font-medium text-muted-foreground"
                                    >Hover en Sidebar:</span
                                >
                                <div
                                    class="flex items-center gap-2 rounded-xs border border-border/40 bg-sidebar-accent px-3 py-2 text-xs font-semibold text-sidebar-accent-foreground"
                                >
                                    <div
                                        class="size-2 animate-pulse rounded-full bg-primary"
                                    />
                                    <span>Módulo (Hover)</span>
                                </div>
                            </div>

                            <!-- Ejemplo de Item Activo en Menú -->
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <span
                                    class="text-xs font-medium text-muted-foreground"
                                    >Item Activo Menú:</span
                                >
                                <div
                                    class="flex items-center gap-2 rounded-xs border-l-2 border-primary bg-primary/10 px-3 py-1.5 text-xs font-bold text-primary"
                                >
                                    <span>Usuarios (Activo)</span>
                                </div>
                            </div>

                            <!-- Ejemplo de Badges y Tags -->
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <span
                                    class="text-xs font-medium text-muted-foreground"
                                    >Badges y Estados:</span
                                >
                                <span
                                    class="rounded-xs border border-primary/20 bg-primary/10 px-2.5 py-1 text-[11px] font-bold tracking-wider text-primary uppercase"
                                >
                                    F001 — EMITIDA
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Paso 3: Paletas rápidas -->
            <div class="space-y-3 border-t border-border/60 pt-2">
                <label
                    class="block text-xs font-bold tracking-wider text-foreground uppercase"
                >
                    Paletas Rápidas
                </label>

                <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                    <button
                        v-for="preset in presets"
                        :key="preset.hex"
                        type="button"
                        class="flex cursor-pointer items-center gap-2.5 rounded-xs border p-2.5 text-left transition-all"
                        :class="
                            tempColor.toLowerCase() === preset.hex.toLowerCase()
                                ? 'border-foreground bg-muted/60 shadow-xs ring-1 ring-foreground/20'
                                : 'border-border/80 bg-card hover:bg-muted/40'
                        "
                        @click="seleccionarPreset(preset.hex)"
                    >
                        <div
                            class="flex size-6 shrink-0 items-center justify-center rounded-xs border border-black/10 text-white shadow-2xs"
                            :style="{ backgroundColor: preset.hex }"
                        >
                            <Check
                                v-if="
                                    tempColor.toLowerCase() ===
                                    preset.hex.toLowerCase()
                                "
                                class="size-3.5 stroke-[3]"
                            />
                        </div>
                        <div class="min-w-0">
                            <p
                                class="truncate text-xs font-bold text-foreground"
                            >
                                {{ preset.name }}
                            </p>
                            <p
                                class="font-mono text-[10px] text-muted-foreground"
                            >
                                {{ preset.hex }}
                            </p>
                        </div>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
