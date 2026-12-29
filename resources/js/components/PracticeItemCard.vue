<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import type { PracticeItem } from '@/components/PracticePanel.vue';
import { Button } from '@/components/ui/button';
import { dispute as disputeGrade } from '@/routes/practice-attempts';
import { store as storeAttempt } from '@/routes/practice-items/attempts';

const props = defineProps<{
    item: PracticeItem;
    number: number;
    typeLabel: string;
    open: boolean;
}>();

const levels = ['', 'Misses most points', 'Partly there', 'Solid', 'Strong'];
const chip = 'rounded bg-muted px-1.5 py-0.5 text-xs text-muted-foreground';
const scoreChip = (score: number) => [
    'rounded px-1.5 py-0.5 text-xs font-medium',
    score >= 3
        ? 'bg-success-soft text-success'
        : 'bg-warning-soft text-warning',
];

const latest = computed(() => props.item.attempts[0] ?? null);
const scores = computed(() =>
    props.item.attempts
        .filter((a) => a.score !== null)
        .map((a) => a.score)
        .reverse(),
);

// "I disagree": the owner says what the grade missed, and the answer is graded again with that note.
const disagreeing = ref(false);
const disagree = useForm({ note: '' });
const sendDisagree = () =>
    disagree.post(disputeGrade(latest.value!.id).url, {
        preserveScroll: true,
        onSuccess: () => {
            disagree.reset();
            disagreeing.value = false;
        },
    });

const form = useForm({ answer: '' });
const send = () =>
    form.post(storeAttempt(props.item.id).url, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
</script>

<template>
    <li class="rounded-md border" data-test="practice-item">
        <details :open="open">
            <summary class="cursor-pointer p-3">
                <span class="inline-flex flex-wrap items-center gap-1.5">
                    <span class="text-xs font-medium">{{ number }}.</span>
                    <span :class="chip">{{ typeLabel }}</span>
                    <span :class="chip">{{ item.skill }}</span>
                    <span :class="chip">{{ item.difficulty }}</span>
                    <span
                        v-if="latest?.score"
                        :class="scoreChip(latest.score)"
                        data-test="practice-score"
                        >{{ latest.score }}/4</span
                    >
                </span>
                <span class="mt-1 block text-sm">{{ item.question }}</span>
            </summary>

            <div class="grid gap-3 px-3 pb-3 text-sm">
                <p v-if="item.why" class="text-xs text-muted-foreground">
                    They want to learn: {{ item.why }}
                </p>

                <div
                    v-if="latest"
                    class="grid gap-2"
                    data-test="practice-feedback"
                >
                    <p
                        v-if="
                            latest.status === 'queued' ||
                            (latest.status === 'waiting' && latest.running)
                        "
                        class="text-muted-foreground"
                    >
                        Grading your answer…
                    </p>
                    <p
                        v-else-if="latest.status === 'waiting'"
                        class="text-muted-foreground"
                    >
                        Saved. Press “Grade answers” above when you have
                        answered a few.
                    </p>
                    <p
                        v-else-if="latest.status === 'failed'"
                        class="text-danger"
                    >
                        Could not grade this answer: {{ latest.error }}
                    </p>
                    <template v-else-if="latest.score && latest.feedback">
                        <p>
                            <span :class="scoreChip(latest.score)"
                                >{{ latest.score }}/4</span
                            >
                            {{ levels[latest.score] }}
                            <span
                                v-if="scores.length > 1"
                                class="text-xs text-muted-foreground"
                            >
                                · your tries: {{ scores.join(' → ') }}</span
                            >
                        </p>
                        <ul
                            v-if="latest.feedback.covered.length"
                            class="grid gap-1"
                        >
                            <li
                                v-for="c in latest.feedback.covered"
                                :key="c.point"
                            >
                                <span class="text-success">✓</span>
                                <span>{{ c.point }}</span>
                                <span class="text-muted-foreground"
                                    >: “{{ c.quote }}”</span
                                >
                            </li>
                        </ul>
                        <ul
                            v-if="latest.feedback.missed.length"
                            class="grid gap-1"
                        >
                            <li v-for="m in latest.feedback.missed" :key="m">
                                <span class="text-danger">✗</span> {{ m }}
                            </li>
                        </ul>
                        <p v-if="latest.feedback.next_step">
                            <span class="font-medium">Next try:</span>
                            {{ latest.feedback.next_step }}
                        </p>
                        <div
                            v-if="latest.feedback.rewrite"
                            class="rounded-md bg-muted p-3"
                        >
                            <p class="text-xs font-medium">
                                Your answer, tightened (only your facts: fill in
                                the [brackets])
                            </p>
                            <p class="mt-1 whitespace-pre-line">
                                {{ latest.feedback.rewrite }}
                            </p>
                        </div>
                        <p
                            v-if="latest.first_score !== null"
                            class="text-xs text-muted-foreground"
                            data-test="practice-regraded"
                        >
                            Graded again after your note (was
                            {{ latest.first_score }}/4): “{{ latest.dispute }}”
                        </p>
                        <div>
                            <Button
                                v-if="!disagreeing"
                                size="sm"
                                variant="outline"
                                data-test="practice-disagree"
                                @click="disagreeing = true"
                                >I disagree</Button
                            >
                            <form
                                v-else
                                class="grid gap-2"
                                @submit.prevent="sendDisagree"
                            >
                                <textarea
                                    v-model="disagree.note"
                                    rows="2"
                                    class="w-full rounded-md border border-input bg-card px-3 py-2 text-sm shadow-xs"
                                    aria-label="What the grade missed"
                                    placeholder="What did the grade miss?"
                                />
                                <InputError :message="disagree.errors.note" />
                                <div class="flex gap-2">
                                    <Button
                                        size="sm"
                                        type="submit"
                                        :disabled="
                                            disagree.processing ||
                                            !disagree.note.trim()
                                        "
                                        >Grade again</Button
                                    >
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        type="button"
                                        @click="disagreeing = false"
                                        >Cancel</Button
                                    >
                                </div>
                            </form>
                        </div>
                    </template>
                    <details class="text-xs text-muted-foreground">
                        <summary class="cursor-pointer">Your answer</summary>
                        <p class="mt-1 whitespace-pre-line">
                            {{ latest.answer }}
                        </p>
                    </details>
                </div>

                <form class="grid gap-2" @submit.prevent="send">
                    <label
                        :for="`answer-${item.id}`"
                        class="text-xs font-medium"
                        >{{
                            latest
                                ? 'Try again, in your own words'
                                : 'Your answer'
                        }}</label
                    >
                    <textarea
                        :id="`answer-${item.id}`"
                        v-model="form.answer"
                        rows="5"
                        class="w-full rounded-md border border-input bg-card px-3 py-2 text-sm shadow-xs"
                        placeholder="Answer as you would say it in the interview."
                        data-test="practice-answer"
                    />
                    <InputError :message="form.errors.answer" />
                    <div>
                        <Button
                            size="sm"
                            type="submit"
                            :disabled="form.processing || !form.answer.trim()"
                            >Submit answer</Button
                        >
                    </div>
                </form>

                <details>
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
                        [Brackets] mark facts only you can give, from your own
                        experience.
                    </p>
                </details>
            </div>
        </details>
    </li>
</template>
