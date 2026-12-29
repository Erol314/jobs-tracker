<script setup lang="ts">
import { Info } from '@lucide/vue';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';

// An ⓘ beside a label: the explanation shows on hover or keyboard focus instead of taking a paragraph under the field.
defineProps<{ label: string }>();

const trigger =
    'inline-flex rounded-full align-middle text-muted-foreground hover:text-foreground ' +
    'focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none';
</script>

<template>
    <TooltipProvider :delay-duration="100">
        <Tooltip>
            <TooltipTrigger as-child>
                <button
                    type="button"
                    :class="trigger"
                    :aria-label="`About ${label}`"
                    data-test="help-tip"
                >
                    <Info class="size-3.5" />
                </button>
            </TooltipTrigger>
            <TooltipContent class="max-w-xs">
                <slot />
            </TooltipContent>
        </Tooltip>
    </TooltipProvider>
</template>
