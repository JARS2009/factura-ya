<script setup lang="ts">
import type { SidebarProps } from "."
import { cn } from "@/lib/utils"
import { Sheet, SheetContent } from '@/components/ui/sheet'
import SheetDescription from '@/components/ui/sheet/SheetDescription.vue'
import SheetHeader from '@/components/ui/sheet/SheetHeader.vue'
import SheetTitle from '@/components/ui/sheet/SheetTitle.vue'
import { SIDEBAR_WIDTH_MOBILE, useSidebar } from "./utils"

defineOptions({
  inheritAttrs: false,
})

const props = withDefaults(defineProps<SidebarProps>(), {
  side: "left",
  variant: "sidebar",
  collapsible: "icon",
})

const { isMobile, state, openMobile, setOpenMobile, isHovered, setIsHovered } = useSidebar()

function handleMouseEnter() {
  if (state.value === 'collapsed' && !isMobile.value) {
    setIsHovered(true)
  }
}

function handleMouseLeave() {
  if (!isMobile.value) {
    setIsHovered(false)
  }
}
</script>

<template>
  <div
    v-if="collapsible === 'none'"
    data-slot="sidebar"
    :class="cn('bg-sidebar text-sidebar-foreground flex h-full w-(--sidebar-width) flex-col', props.class)"
    v-bind="$attrs"
  >
    <slot />
  </div>

  <Sheet v-else-if="isMobile" :open="openMobile" v-bind="$attrs" @update:open="setOpenMobile">
    <SheetContent
      data-sidebar="sidebar"
      data-slot="sidebar"
      data-mobile="true"
      :side="side"
      class="bg-sidebar text-sidebar-foreground w-(--sidebar-width) p-0 [&>button]:hidden rounded-none border-r border-sidebar-border"
      :style="{
        '--sidebar-width': SIDEBAR_WIDTH_MOBILE,
      }"
    >
      <SheetHeader class="sr-only">
        <SheetTitle>Sidebar</SheetTitle>
        <SheetDescription>Displays the mobile sidebar.</SheetDescription>
      </SheetHeader>
      <div class="flex h-full w-full flex-col">
        <slot />
      </div>
    </SheetContent>
  </Sheet>

  <div
    v-else
    class="group peer text-sidebar-foreground hidden md:block"
    data-slot="sidebar"
    :data-state="state"
    :data-collapsible="(state === 'collapsed' && !isHovered) ? collapsible : ''"
    :data-hovered="isHovered"
    :data-variant="variant"
    :data-side="side"
  >
    <!-- This handles the sidebar gap on desktop to prevent main content jump -->
    <div
      :class="cn(
        'relative bg-transparent transition-[width] duration-200 ease-in-out',
        'group-data-[collapsible=offcanvas]:w-0',
        'group-data-[side=right]:rotate-180',
        state === 'collapsed'
          ? (variant === 'floating' || variant === 'inset'
              ? 'w-[calc(var(--sidebar-width-icon)+(--spacing(4)))]'
              : 'w-(--sidebar-width-icon)')
          : 'w-(--sidebar-width)',
      )"
    />
    <div
      @mouseenter="handleMouseEnter"
      @mouseleave="handleMouseLeave"
      :class="cn(
        'fixed inset-y-0 z-30 hidden h-svh transition-[left,right,width,box-shadow] duration-200 ease-in-out md:flex',
        side === 'left'
          ? 'left-0 group-data-[collapsible=offcanvas]:left-[calc(var(--sidebar-width)*-1)]'
          : 'right-0 group-data-[collapsible=offcanvas]:right-[calc(var(--sidebar-width)*-1)]',
        // Adjust width for icon vs expanded state
        variant === 'floating' || variant === 'inset'
          ? (state === 'collapsed' && !isHovered
              ? 'p-2 w-[calc(var(--sidebar-width-icon)+(--spacing(4))+2px)]'
              : 'p-2 w-[calc(var(--sidebar-width)+(--spacing(4))+2px)]')
          : (state === 'collapsed' && !isHovered
              ? 'w-(--sidebar-width-icon) group-data-[side=left]:border-r group-data-[side=right]:border-l'
              : 'w-(--sidebar-width) group-data-[side=left]:border-r group-data-[side=right]:border-l'),
        state === 'collapsed' && isHovered && 'shadow-2xl bg-sidebar border-sidebar-border z-50',
        props.class,
      )"
      v-bind="$attrs"
    >
      <div
        data-sidebar="sidebar"
        :class="cn(
          'relative overflow-hidden bg-sidebar group-data-[variant=floating]:border-sidebar-border flex h-full w-full flex-col group-data-[variant=floating]:rounded-none group-data-[variant=floating]:border group-data-[variant=floating]:shadow-sm',
          state === 'collapsed' && isHovered && 'shadow-2xl border-r border-sidebar-border',
        )"
      >
        <slot />
      </div>
    </div>
  </div>
</template>
