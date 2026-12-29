<script setup lang="ts">
import type { HTMLAttributes, Ref } from "vue"
import { defaultDocument, useEventListener, useMediaQuery, useMounted, useVModel } from "@vueuse/core"
import { TooltipProvider } from "reka-ui"
import { router } from "@inertiajs/vue3"
import { computed, onBeforeUnmount, ref } from "vue"
import { framed } from "@/lib/framed"
import { cn } from "@/lib/utils"
import { provideSidebarContext, SIDEBAR_COOKIE_MAX_AGE, SIDEBAR_COOKIE_NAME, SIDEBAR_KEYBOARD_SHORTCUT, SIDEBAR_WIDTH, SIDEBAR_WIDTH_ICON } from "./utils"

const props = withDefaults(defineProps<{
  defaultOpen?: boolean
  open?: boolean
  class?: HTMLAttributes["class"]
}>(), {
  defaultOpen: !defaultDocument?.cookie.includes(`${SIDEBAR_COOKIE_NAME}=false`),
  open: undefined,
})

const emits = defineEmits<{
  "update:open": [open: boolean]
}>()

// The server does not know the screen, so the page starts as on a desktop and switches once it is up.
const mounted = useMounted()
const small = useMediaQuery("(max-width: 768px)")
const isMobile = computed(() => mounted.value && small.value)
const openMobile = ref(false)

const open = useVModel(props, "open", emits, {
  defaultValue: props.defaultOpen ?? false,
  passive: (props.open === undefined) as false,
}) as Ref<boolean>

function setOpen(value: boolean) {
  open.value = value // emits('update:open', value)

  // This sets the cookie to keep the sidebar state.
  document.cookie = `${SIDEBAR_COOKIE_NAME}=${open.value}; path=/; max-age=${SIDEBAR_COOKIE_MAX_AGE}`
}

function setOpenMobile(value: boolean) {
  openMobile.value = value
}

// Helper to toggle the sidebar.
function toggleSidebar() {
  return isMobile.value ? setOpenMobile(!openMobile.value) : setOpen(!open.value)
}

useEventListener("keydown", (event: KeyboardEvent) => {
  if (framed) return // a page inside a window has no panel
  if (event.key === SIDEBAR_KEYBOARD_SHORTCUT && (event.metaKey || event.ctrlKey)) {
    event.preventDefault()
    toggleSidebar()
  }
})

// We add a state so that we can do data-state="expanded" or "collapsed".
// This makes it easier to style the sidebar with Tailwind classes.
const state = computed(() => open.value ? "expanded" : "collapsed")

// "open" means pinned. An unpinned panel hides at the left edge and peeks out over the page while the pointer is on
// it, the keyboard is in it, or one of its menus is open. The short delays keep it from flickering.
const hovered = ref(false)
const focused = ref(false)
const held = ref(false)
const peek = computed(() => !open.value && !isMobile.value && (hovered.value || focused.value || held.value))

let timer: ReturnType<typeof setTimeout> | undefined
function hoverPanel(on: boolean) {
  clearTimeout(timer)
  timer = setTimeout(() => (hovered.value = on), on ? 60 : 220)
}
onBeforeUnmount(() => clearTimeout(timer))
/** Away at once, even with the pointer still on it. */
function hidePanel() {
  clearTimeout(timer)
  hovered.value = focused.value = held.value = false
}

const PANEL = "[data-slot='sidebar-panel']"
useEventListener("keydown", (event: KeyboardEvent) => {
  if (event.key === "Escape" && peek.value && !held.value) {
    // Focus must not stay in a panel that is out of sight.
    if (document.activeElement?.closest(PANEL)) {
      document.querySelector<HTMLElement>("[data-sidebar='trigger']")?.focus()
    }
    hidePanel()
  }
})
// A finger does not hover: a tap at the screen edge brings the panel out until the next tap beside it.
useEventListener(defaultDocument, "pointerdown", (event: PointerEvent) => {
  if (event.pointerType === "mouse" || !hovered.value) return
  if (!(event.target as Element).closest(`${PANEL}, [data-slot='sidebar-edge'], [role=menu]`)) hovered.value = false
})
// On a phone the panel lies over the page that was just opened.
onBeforeUnmount(router.on("navigate", () => (openMobile.value = false)))

provideSidebarContext({
  peek,
  hoverPanel,
  focusPanel: on => (focused.value = on),
  holdPanel: on => (held.value = on),
  hidePanel,
  state,
  open,
  setOpen,
  isMobile,
  openMobile,
  setOpenMobile,
  toggleSidebar,
})
</script>

<template>
  <TooltipProvider :delay-duration="0">
    <div
      data-slot="sidebar-wrapper"
      :style="{
        '--sidebar-width': SIDEBAR_WIDTH,
        '--sidebar-width-icon': SIDEBAR_WIDTH_ICON,
      }"
      :class="cn('group/sidebar-wrapper has-data-[variant=inset]:bg-sidebar flex min-h-svh w-full', props.class)"
      v-bind="$attrs"
    >
      <slot />
    </div>
  </TooltipProvider>
</template>
