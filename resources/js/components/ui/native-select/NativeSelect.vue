<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { ChevronDown } from "@lucide/vue"
import { cn } from "@/lib/utils"

defineOptions({ inheritAttrs: false })
const props = defineProps<{ class?: HTMLAttributes["class"] }>()
const model = defineModel<string | number | null>()
</script>

<template>
  <div :class="cn('relative w-full min-w-0', props.class)" data-slot="native-select">
    <select
      v-model="model"
      v-bind="$attrs"
      :class="cn(
        'dark:bg-input/30 border-input h-9 w-full appearance-none truncate rounded-md border bg-card py-1 pr-8 pl-3',
        'text-base shadow-xs transition-[color,box-shadow] outline-none md:text-sm',
        'focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]',
        'disabled:cursor-not-allowed disabled:opacity-50',
        '[&>option]:bg-popover [&>option]:text-popover-foreground',
      )"
    >
      <slot />
    </select>
    <ChevronDown
      class="text-muted-foreground pointer-events-none absolute top-1/2 right-2.5 size-4 -translate-y-1/2"
    />
  </div>
</template>
