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
  collapsible: "offcanvas",
})

const { isMobile, state, openMobile, setOpenMobile, peek, hoverPanel, focusPanel } = useSidebar()

// A finger that is lifted also "leaves"; the provider closes the panel after a tap beside it.
const onHover = (event: PointerEvent, on: boolean) => {
  if (event.pointerType === "mouse") hoverPanel(on)
}

// Only the keyboard opens the panel by focus: a click on a link also focuses it, and must not keep the panel out.
const onFocusIn = (event: FocusEvent) =>
  focusPanel((event.target as HTMLElement).matches(":focus-visible"))
const onFocusOut = (event: FocusEvent) => {
  const next = event.relatedTarget as Node | null
  if (!next || !(event.currentTarget as HTMLElement).contains(next)) focusPanel(false)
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
      class="bg-sidebar text-sidebar-foreground w-(--sidebar-width) p-0 [&>button]:hidden"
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
    :data-collapsible="state === 'collapsed' ? collapsible : ''"
    :data-variant="variant"
    :data-side="side"
  >
    <!-- This is what handles the sidebar gap on desktop  -->
    <div
      :class="cn(
        'relative w-(--sidebar-width) bg-transparent transition-[width] duration-200 ease-linear',
        'group-data-[collapsible=offcanvas]:w-0',
        'group-data-[side=right]:rotate-180',
        variant === 'floating' || variant === 'inset'
          ? 'group-data-[collapsible=icon]:w-[calc(var(--sidebar-width-icon)+(--spacing(4)))]'
          : 'group-data-[collapsible=icon]:w-(--sidebar-width-icon)',
      )"
    />
    <!-- The strip at the screen edge that brings an unpinned panel out. -->
    <div
      v-if="collapsible === 'offcanvas' && state === 'collapsed'"
      data-slot="sidebar-edge"
      :class="cn(
        'group/edge fixed inset-y-0 z-20 hidden w-4 items-center md:flex',
        side === 'left' ? 'left-0 justify-start' : 'right-0 justify-end',
      )"
      aria-hidden="true"
      @pointerenter="onHover($event, true)"
      @pointerleave="onHover($event, false)"
      @click="hoverPanel(true)"
    >
      <span
        :class="cn(
          'bg-sidebar-foreground/30 group-hover/edge:bg-sidebar-primary h-14 w-1 rounded-full transition-colors',
          side === 'left' ? 'ml-0.5' : 'mr-0.5',
        )"
      />
    </div>
    <div
      data-slot="sidebar-panel"
      :data-peek="peek"
      :class="cn(
        'fixed inset-y-0 hidden h-svh w-(--sidebar-width) md:flex',
        'transition-[translate,width,box-shadow] duration-200 ease-out',
        peek ? 'bg-sidebar z-40 shadow-2xl' : 'z-10',
        side === 'left' ? 'left-0' : 'right-0',
        !peek && (side === 'left'
          ? 'group-data-[collapsible=offcanvas]:-translate-x-full'
          : 'group-data-[collapsible=offcanvas]:translate-x-full'),
        // Adjust the padding for floating and inset variants.
        variant === 'floating' || variant === 'inset'
          ? 'p-2 group-data-[collapsible=icon]:w-[calc(var(--sidebar-width-icon)+(--spacing(4))+2px)]'
          : 'group-data-[collapsible=icon]:w-(--sidebar-width-icon) group-data-[side=left]:border-r group-data-[side=right]:border-l',
        props.class,
      )"
      v-bind="$attrs"
      @pointerenter="onHover($event, true)"
      @pointerleave="onHover($event, false)"
      @focusin="onFocusIn"
      @focusout="onFocusOut"
    >
      <div
        data-sidebar="sidebar"
        class="bg-sidebar group-data-[variant=floating]:border-sidebar-border flex h-full w-full flex-col group-data-[variant=floating]:rounded-lg group-data-[variant=floating]:border group-data-[variant=floating]:shadow-sm"
      >
        <slot />
      </div>
    </div>
  </div>
</template>
