<script setup lang="ts">
import { router, useForm, usePoll } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import PracticeItemCard from '@/components/PracticeItemCard.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    grade as gradePractice,
    store as storePractice,
} from '@/routes/jobs/practice';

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
    tries: number;
    attempts: PracticeAttempt[];
};

export type PracticeAttempt = {
    id: number;
    status: 'queued' | 'waiting' | 'done' | 'failed';
    running: boolean;
    answer: string;
    model: string;
    score: number | null;
    error: string | null;
    dispute: string | null;
    first_score: number | null;
    created_at: string;
    feedback: {
        covered: { point: string; quote: string }[];
        missed: string[];
        next_step: string;
        rewrite: string;
    } | null;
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
    ungraded: number;
    grading: boolean;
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

const grade = () =>
    router.post(gradePractice(props.jobId).url, {}, { preserveScroll: true });

// Open the first question not answered yet, once: later answers must not fold up what the owner is reading.
const firstOpen = props.practice.items.find((i) => i.tries === 0)?.id;

// Reload every 3 s while Claude writes questions or grades answers, so they show up on their own.
const poll = usePoll(
    3000,
    { only: ['practice'] },
    { autoStart: false, keepAlive: false },
);
watch(
    () => busy.value || props.practice.grading,
    (on) => (on ? poll.start() : poll.stop()),
    { immediate: true },
);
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
            practising first. Answer in your own words to get a grade, what you
            covered and missed, and your answer tightened from your own facts.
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

        <div
            v-if="practice.ungraded"
            class="mt-4 flex flex-wrap items-center gap-2 text-sm"
        >
            <Button size="sm" data-test="grade-answers" @click="grade"
                >Grade {{ practice.ungraded }}
                {{ practice.ungraded === 1 ? 'answer' : 'answers' }}</Button
            >
            <span class="text-muted-foreground"
                >Saved answers not graded yet are graded together.</span
            >
        </div>

        <ol v-if="practice.items.length" class="mt-4 grid gap-3">
            <PracticeItemCard
                v-for="(item, n) in practice.items"
                :key="item.id"
                :item="item"
                :number="n + 1"
                :type-label="typeLabels[item.type]"
                :open="item.id === firstOpen"
            />
        </ol>
        <p
            v-if="practice.items.length"
            class="mt-3 text-xs text-muted-foreground"
        >
            Grades are practice feedback from Claude, not a verdict. Check facts
            that matter in your field against a trusted source.
        </p>
    </section>
</template>
