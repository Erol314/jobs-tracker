<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { ref, watch } from "vue"
import { cn } from "@/lib/utils"

const props = defineProps<{ class?: HTMLAttributes["class"] }>()
const model = defineModel<File | null>()

const input = ref<HTMLInputElement | null>(null)
const pick = () => (model.value = input.value?.files?.[0] ?? null)

// A form that resets sets the file to null; the browser keeps showing the old name unless it is cleared here.
watch(model, (file) => {
  if (!file && input.value) input.value.value = ""
})
</script>

<template>
  <input
    ref="input"
    type="file"
    data-slot="file-input"
    :class="cn(
      'text-muted-foreground dark:bg-input/30 border-input h-9 w-full min-w-0 cursor-pointer rounded-md border bg-card',
      'pr-3 text-sm shadow-xs transition-[color,box-shadow] outline-none',
      'file:bg-secondary file:text-secondary-foreground file:mr-3 file:h-full',
      'file:cursor-pointer file:border-0 file:px-3',
      'file:text-sm file:font-medium focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]',
      props.class,
    )"
    @change="pick"
  >
</template>
