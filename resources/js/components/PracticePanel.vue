<script setup lang="ts">
import { useForm, usePoll } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { store as storePractice } from '@/routes/jobs/practice';

export type PracticeItem = {
    id: number;
    skill: string;
    requirement: string | null;
    type: keyof typeof typeLabels;
    difficulty: 'easy' | 'medium' | 'hard';
    question: string;
    why: string | null;
    points: string[];
    reference: string | null;
};

export type Practice = {
    set: {
        id: number;
        status: 'queued' | 'waiting' | 'done' | 'failed';
        running: boolean;
        model: string;
        focus: string | null;
        error: string | null;
    } | null;
    items: PracticeItem[];
};

const props = defineProps<{
    jobId: number;
    practice: Practice;
    highlight: boolean;
}>();

const typeLabels = {
    knowledge: 'Knowledge',
    situational: 'What would you do',
    behavioural: 'Tell me about a time',
    cv: 'About your CV',
    gap: 'Not on your CV',
    case: 'Case',
    explain: 'Explain it simply',
} as const;

const field =
    'w-full rounded-md border border-input bg-card px-3 py-2 text-sm shadow-xs';
const chip = 'rounded bg-muted px-1.5 py-0.5 text-xs text-muted-foreground';

const form = useForm({ focus: '' });
const make = () =>
    form.post(storePractice(props.jobId).url, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });

const busy = computed(
    () =>
        props.practice.set?.status === 'queued' ||
        !!props.practice.set?.running,
);

// Reload every 3 s while Claude writes the questions, so they show up on their own.
const poll = usePoll(
    3000,
    { only: ['practice'] },
    { autoStart: false, keepAlive: false },
);
watch(busy, (on) => (on ? poll.start() : poll.stop()), { immediate: true });
</script>

<template>
    <section
        :class="[
            'rounded-lg border bg-card p-4',
            highlight ? 'border-primary' : '',
        ]"
        data-test="practice"
    >
        <h2 class="font-medium">Interview practice</h2>
        <p class="mt-1 text-sm text-muted-foreground">
            Questions an interviewer for this job is likely to ask, made from
            the posting's requirements and your CV, the ones most worth
            practising first. Answer each one aloud or on paper before you look
            at what a strong answer covers.
        </p>

        <form
            class="mt-3 grid gap-3 sm:grid-cols-[1fr_auto] sm:items-end"
            @submit.prevent="make"
        >
            <div class="grid gap-1">
                <Label for="practice-focus">Focus (optional)</Label>
                <input
                    id="practice-focus"
                    v-model="form.focus"
                    :class="field"
                    placeholder="e.g. month-end close, or questions about my last job"
                />
            </div>
            <Button
                type="submit"
                :disabled="form.processing || busy"
                data-test="make-practice"
                >{{
                    practice.items.length
                        ? 'More questions'
                        : 'Make practice questions'
                }}</Button
            >
            <InputError class="sm:col-span-2" :message="form.errors.focus" />
        </form>

        <p v-if="busy" class="mt-3 text-sm text-muted-foreground">
            {{
                practice.set?.running
                    ? 'Claude Code is writing the questions… It usually takes a minute or two.'
                    : 'Claude is writing the questions…'
            }}
        </p>
        <p
            v-else-if="practice.set?.status === 'failed'"
            class="mt-3 text-sm text-danger"
        >
            Could not write the questions: {{ practice.set.error }}
        </p>

        <ol v-if="practice.items.length" class="mt-4 grid gap-3">
            <li
                v-for="(item, n) in practice.items"
                :key="item.id"
                class="rounded-md border p-3"
                data-test="practice-item"
            >
                <div class="flex flex-wrap items-center gap-1.5">
                    <span class="text-xs font-medium">{{ n + 1 }}.</span>
                    <span :class="chip">{{ typeLabels[item.type] }}</span>
                    <span :class="chip">{{ item.skill }}</span>
                    <span :class="chip">{{ item.difficulty }}</span>
                </div>
                <p class="mt-2 text-sm">{{ item.question }}</p>
                <p v-if="item.why" class="mt-1 text-xs text-muted-foreground">
                    They want to learn: {{ item.why }}
                </p>
                <details class="mt-2 text-sm">
                    <summary class="cursor-pointer text-muted-foreground">
                        What a strong answer covers
                    </summary>
                    <ul class="mt-2 list-disc pl-5">
                        <li v-for="p in item.points" :key="p">{{ p }}</li>
                    </ul>
                    <p
                        v-if="item.reference"
                        class="mt-2 whitespace-pre-line text-muted-foreground"
                    >
                        {{ item.reference }}
                    </p>
                    <p class="mt-2 text-xs text-muted-foreground">
                        [Brackets] mark facts only you can give: your own
                        experience, never invented.
                    </p>
                </details>
            </li>
        </ol>
    </section>
</template>
