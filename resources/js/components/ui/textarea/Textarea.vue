<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "@/lib/utils"

const props = defineProps<{ class?: HTMLAttributes["class"] }>()
const model = defineModel<string | null>()
</script>

<template>
  <textarea
    v-model="model"
    data-slot="textarea"
    :class="cn(
      'placeholder:text-muted-foreground dark:bg-input/30 border-input',
      'w-full min-w-0 rounded-md border bg-card px-3 py-2',
      'text-base shadow-xs transition-[color,box-shadow] outline-none md:text-sm',
      'focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]',
      'disabled:cursor-not-allowed disabled:opacity-50',
      props.class,
    )"
  />
</template>
