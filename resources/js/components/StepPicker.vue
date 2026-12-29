<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { computed } from 'vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { HINTS } from '@/lib/chipHints';
import { STEPS, stepLabel } from '@/lib/stages';
import { step as setStep } from '@/routes/jobs';

// The step inside a stage (interview round, offer negotiating…) as a chip that opens a menu of the stage's steps.
const props = defineProps<{
    jobId: number;
    stage: string;
    step: string | null;
}>();

const steps = computed(() => STEPS[props.stage] ?? []);
const pick = (step: string | null) =>
    router.patch(setStep(props.jobId).url, { step }, { preserveScroll: true });
</script>

<template>
    <DropdownMenu v-if="steps.length">
        <DropdownMenuTrigger
            class="inline-flex min-h-6 items-center gap-0.5 rounded-md border px-1.5 py-0.5 text-xs font-medium"
            :class="
                step
                    ? 'border-primary/40 bg-primary/10 text-primary'
                    : 'border-dashed text-muted-foreground hover:text-foreground'
            "
            :data-hint="HINTS.step"
            :aria-description="HINTS.step"
            data-test="step-picker"
            @pointerdown.stop
        >
            {{ step ? stepLabel(step) : 'Set step' }}
            <ChevronDown class="size-3" />
        </DropdownMenuTrigger>
        <DropdownMenuContent align="start">
            <DropdownMenuItem
                v-for="s in steps"
                :key="s.key"
                :class="s.key === step ? 'font-semibold' : ''"
                @select="pick(s.key)"
                >{{ s.title }}</DropdownMenuItem
            >
            <template v-if="step">
                <DropdownMenuSeparator />
                <DropdownMenuItem @select="pick(null)"
                    >No step</DropdownMenuItem
                >
            </template>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
