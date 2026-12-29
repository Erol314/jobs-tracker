<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { computed, ref } from 'vue';
import type { JobCardData } from '@/components/JobCard.vue';
import { Button } from '@/components/ui/button';
import { SKIP_REASONS, skipGroups, skipTitle } from '@/lib/skipReasons';
import { edit as jobProfile } from '@/routes/job-profile';
import { override, show } from '@/routes/jobs';

// The auto-skipped jobs as one-line rows, with a chip per skip reason to show one group at a time.
const props = defineProps<{ cards: JobCardData[] }>();

const groups = computed(() => skipGroups(props.cards));
const picked = ref<string | null>(null);
// A group emptied by "Move to inbox" falls back to all jobs.
const reason = computed(() =>
    groups.value.some((g) => g.reason === picked.value) ? picked.value : null,
);
const rows = computed(() =>
    reason.value === null
        ? props.cards
        : props.cards.filter((c) => (c.skip_reason ?? '') === reason.value),
);

const open = ref<Record<number, boolean>>({});
const recordFact = ref<Record<number, boolean>>({});
const restore = (id: number) =>
    router.post(
        override(id).url,
        { record_company_fact: recordFact.value[id] ?? false },
        { preserveScroll: true },
    );

const chip = (active: boolean) => [
    'rounded-full border px-3 py-1 text-sm',
    active
        ? 'border-foreground bg-foreground text-background'
        : 'bg-card text-muted-foreground hover:text-foreground',
];
</script>

<template>
    <p v-if="!cards.length" class="text-sm text-muted-foreground">
        Nothing was skipped.
    </p>
    <template v-else>
        <div class="flex flex-wrap gap-2" data-test="skip-chips">
            <button
                type="button"
                :class="chip(reason === null)"
                :aria-pressed="reason === null"
                @click="picked = null"
            >
                All <span class="ml-1 tabular-nums">{{ cards.length }}</span>
            </button>
            <button
                v-for="g in groups"
                :key="g.reason"
                type="button"
                :class="chip(reason === g.reason)"
                :aria-pressed="reason === g.reason"
                :data-test="`skip-chip-${g.reason}`"
                @click="picked = g.reason"
            >
                {{ skipTitle(g.reason) }}
                <span class="ml-1 tabular-nums">{{ g.count }}</span>
            </button>
        </div>

        <p
            v-if="reason && SKIP_REASONS[reason]?.profile"
            class="text-sm text-muted-foreground"
        >
            Skipped by your job profile settings.
            <Link :href="jobProfile()" class="underline hover:text-foreground"
                >Change them</Link
            >
            if these jobs should reach the inbox.
        </p>

        <ul class="divide-y rounded-lg border bg-card" data-test="skipped-rows">
            <li
                v-for="card in rows"
                :key="card.id"
                class="flex items-start gap-2 px-3 py-2"
            >
                <button
                    type="button"
                    class="mt-0.5 text-muted-foreground hover:text-foreground"
                    :aria-expanded="!!open[card.id]"
                    :aria-label="`Details for ${card.title ?? 'this job'}`"
                    @click="open[card.id] = !open[card.id]"
                >
                    <ChevronRight
                        class="size-4 transition-transform"
                        :class="{ 'rotate-90': open[card.id] }"
                    />
                </button>
                <div class="min-w-0 flex-1 text-sm">
                    <Link
                        :href="show(card.id)"
                        class="font-medium hover:underline"
                        >{{ card.title ?? 'Untitled job' }}</Link
                    >
                    <div class="text-muted-foreground">
                        {{
                            [card.company, card.source]
                                .filter(Boolean)
                                .join(' · ')
                        }}<template v-if="reason === null">
                            · {{ skipTitle(card.skip_reason) }}</template
                        >
                    </div>
                    <p
                        v-if="card.eligibility_reason"
                        :class="[
                            'text-muted-foreground',
                            { 'line-clamp-1': !open[card.id] },
                        ]"
                    >
                        {{ card.eligibility_reason }}
                    </p>
                    <template v-if="open[card.id]">
                        <blockquote
                            v-if="card.quote"
                            class="mt-1 border-l-2 pl-2 text-muted-foreground italic"
                        >
                            “{{ card.quote }}”
                        </blockquote>
                        <label
                            v-if="card.company"
                            class="mt-2 flex items-center gap-2"
                        >
                            <input
                                v-model="recordFact[card.id]"
                                type="checkbox"
                            />
                            {{ card.company }} can hire me
                        </label>
                    </template>
                </div>
                <Button size="sm" variant="outline" @click="restore(card.id)"
                    >Move to inbox</Button
                >
            </li>
        </ul>
    </template>
</template>
