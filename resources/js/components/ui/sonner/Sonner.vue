<script lang="ts" setup>
import type { ToasterProps } from "vue-sonner"
import { CircleCheckIcon, InfoIcon, Loader2Icon, OctagonXIcon, TriangleAlertIcon, XIcon } from "@lucide/vue"
import { Toaster as Sonner } from "vue-sonner"
import { cn } from "@/lib/utils"

import 'vue-sonner/style.css';

const props = withDefaults(defineProps<ToasterProps>(), {
  closeButton: true,
  duration: 4000,
  // Arriba a la derecha (debajo de la cabecera) para no tapar los botones de abajo
  position: 'top-right',
  offset: '60px',
})
</script>

<template>
  <Sonner
    :class="cn('toaster group', props.class)"
    :style="{
      '--normal-bg': 'var(--card, #ffffff)',
      '--normal-text': 'var(--foreground, #09090b)',
      '--normal-border': 'var(--border, #e4e4e7)',
      '--border-radius': '12px',
    }"
    v-bind="props"
  >
    <template #success-icon>
      <div class="size-6 rounded-md bg-emerald-100 dark:bg-emerald-950/70 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0 shadow-2xs">
        <CircleCheckIcon class="size-3.5" />
      </div>
    </template>
    <template #info-icon>
      <div class="size-6 rounded-md bg-sky-100 dark:bg-sky-950/70 text-sky-600 dark:text-sky-400 flex items-center justify-center shrink-0 shadow-2xs">
        <InfoIcon class="size-3.5" />
      </div>
    </template>
    <template #warning-icon>
      <div class="size-6 rounded-md bg-amber-100 dark:bg-amber-950/70 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0 shadow-2xs">
        <TriangleAlertIcon class="size-3.5" />
      </div>
    </template>
    <template #error-icon>
      <div class="size-6 rounded-md bg-rose-100 dark:bg-rose-950/70 text-rose-600 dark:text-rose-400 flex items-center justify-center shrink-0 shadow-2xs">
        <OctagonXIcon class="size-3.5" />
      </div>
    </template>
    <template #loading-icon>
      <div class="size-6 rounded-md bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0 shadow-2xs">
        <Loader2Icon class="size-3.5 animate-spin" />
      </div>
    </template>
    <template #close-icon>
      <XIcon class="size-3.5" />
    </template>
  </Sonner>
</template>

<style>
/* Toast styling: elegante, estructurado y visible sin ser estridente */
[data-sonner-toast] {
  border-radius: 12px !important;
  box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.08), 0 8px 10px -6px rgba(0, 0, 0, 0.03) !important;
  font-family: inherit !important;
  padding: 12px 14px !important;
  gap: 10px !important;
  border: 1px solid var(--border, #e4e4e7) !important;
  background-color: var(--card, #ffffff) !important;
  color: var(--foreground, #09090b) !important;
}

[data-sonner-toast] [data-icon] {
  width: auto !important;
  height: auto !important;
  margin: 0 !important;
}

[data-sonner-toast] [data-content] {
  gap: 2px !important;
}

/* Alerta de Advertencia (Warning) */
[data-sonner-toast][data-type='warning'] {
  border-left: 4px solid #f59e0b !important;
  border-color: #fef08a #fef08a #fef08a #f59e0b !important;
  background: linear-gradient(to right, #fffdf5, #ffffff 40%) !important;
}
.dark [data-sonner-toast][data-type='warning'] {
  border-left: 4px solid #f59e0b !important;
  border-color: #78350f #78350f #78350f #f59e0b !important;
  background: linear-gradient(to right, rgba(120, 53, 15, 0.2), var(--card, #18181b) 40%) !important;
}

/* Alerta de Éxito (Success) */
[data-sonner-toast][data-type='success'] {
  border-left: 4px solid #10b981 !important;
  border-color: #bbf7d0 #bbf7d0 #bbf7d0 #10b981 !important;
  background: linear-gradient(to right, #f6fdf9, #ffffff 40%) !important;
}
.dark [data-sonner-toast][data-type='success'] {
  border-left: 4px solid #10b981 !important;
  border-color: #065f46 #065f46 #065f46 #10b981 !important;
  background: linear-gradient(to right, rgba(6, 95, 70, 0.2), var(--card, #18181b) 40%) !important;
}

/* Alerta de Error */
[data-sonner-toast][data-type='error'] {
  border-left: 4px solid #f43f5e !important;
  border-color: #fecdd3 #fecdd3 #fecdd3 #f43f5e !important;
  background: linear-gradient(to right, #fff5f5, #ffffff 40%) !important;
}
.dark [data-sonner-toast][data-type='error'] {
  border-left: 4px solid #f43f5e !important;
  border-color: #881337 #881337 #881337 #f43f5e !important;
  background: linear-gradient(to right, rgba(136, 19, 55, 0.2), var(--card, #18181b) 40%) !important;
}

/* Alerta de Información (Info) */
[data-sonner-toast][data-type='info'] {
  border-left: 4px solid #0ea5e9 !important;
  border-color: #bae6fd #bae6fd #bae6fd #0ea5e9 !important;
  background: linear-gradient(to right, #f0f9ff, #ffffff 40%) !important;
}
.dark [data-sonner-toast][data-type='info'] {
  border-left: 4px solid #0ea5e9 !important;
  border-color: #075985 #075985 #075985 #0ea5e9 !important;
  background: linear-gradient(to right, rgba(7, 89, 133, 0.2), var(--card, #18181b) 40%) !important;
}
</style>
