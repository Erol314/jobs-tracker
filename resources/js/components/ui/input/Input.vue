<!-- Generic: the model has the type of the field it is bound to (a string, or a number for type="number"). -->
<script setup lang="ts" generic="T extends string | number">
import type { HTMLAttributes } from "vue"
import { computed, shallowRef } from "vue"
import { cn } from "@/lib/utils"

const props = defineProps<{
  defaultValue?: T
  modelValue?: T
  class?: HTMLAttributes["class"]
}>()

const emits = defineEmits<{
  (e: "update:modelValue", payload: T): void
}>()

// Without a v-model it keeps its own value, starting from defaultValue (an uncontrolled form field).
const local = shallowRef(props.defaultValue)
const modelValue = computed({
  get: () => props.modelValue ?? local.value,
  set: (value: T) => {
    local.value = value
    emits("update:modelValue", value)
  },
})
</script>

<template>
  <input
    v-model="modelValue"
    data-slot="input"
    :class="cn(
      'file:text-foreground placeholder:text-muted-foreground selection:bg-primary selection:text-primary-foreground dark:bg-input/30 border-input h-9 w-full min-w-0 rounded-md border bg-card px-3 py-1 text-base shadow-xs transition-[color,box-shadow] outline-none file:inline-flex file:h-7 file:border-0 file:bg-transparent file:text-sm file:font-medium disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 md:text-sm',
      'focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]',
      'aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40 aria-invalid:border-destructive',
      props.class,
    )"
  >
</template>
