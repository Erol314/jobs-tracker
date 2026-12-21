<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { VueDraggable } from 'vue-draggable-plus';
import JobCard from '@/components/JobCard.vue';
import type { JobCardData } from '@/components/JobCard.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { board } from '@/routes';
import { create, override, stage } from '@/routes/jobs';

const props = defineProps<{
    view: 'board' | 'skipped';
    lanes?: Record<string, JobCardData[]>;
    skipped?: JobCardData[];
    skipped_count?: number;
    closedReasons: string[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Board', href: board() }] },
});

const laneTitles: Record<string, string> = {
    inbox: 'Inbox',
    shortlisted: 'Shortlisted',
    applied: 'Applied',
    in_process: 'In process',
    offer: 'Offer',
    closed: 'Closed',
};
const label = (v: string) => v.replaceAll('_', ' ');

// Local copy the drag library can mutate; refreshed whenever the server sends new props.
const lanes = ref<Record<string, JobCardData[]>>({});
watch(
    () => props.lanes,
    (value) => (lanes.value = JSON.parse(JSON.stringify(value ?? {}))),
    { immediate: true },
);

const closing = ref<number | null>(null);
const recordFact = ref<Record<number, boolean>>({});

const moveTo = (id: number, to: string, closedReason?: string) =>
    router.patch(
        stage(id).url,
        { stage: to, closed_reason: closedReason ?? null },
        { preserveScroll: true },
    );

const onAdd = (to: string, event: { newIndex?: number }) => {
    const card = lanes.value[to][event.newIndex ?? 0];
    if (!card) return;
    if (to === 'closed') {
        closing.value = card.id; // ask for the reason first
    } else {
        moveTo(card.id, to);
    }
};

const close = (reason: string) => {
    if (closing.value !== null) moveTo(closing.value, 'closed', reason);
    closing.value = null;
};

const cancelClose = (open: boolean) => {
    if (open || closing.value === null) return;
    closing.value = null;
    router.reload(); // put the card back where it was
};

const restore = (id: number) =>
    router.post(
        override(id).url,
        { record_company_fact: recordFact.value[id] ?? false },
        { preserveScroll: true },
    );
</script>

<template>
    <Head title="Board" />

    <div class="flex h-full flex-col gap-4 p-4">
        <div class="flex items-center gap-3">
            <h1 class="text-lg font-semibold">
                {{ view === 'skipped' ? 'Auto-skipped jobs' : 'Board' }}
            </h1>
            <Link
                v-if="view === 'board'"
                :href="board({ query: { view: 'skipped' } })"
                class="text-sm text-muted-foreground hover:underline"
            >
                Auto-skipped ({{ skipped_count }})
            </Link>
            <Link
                v-else
                :href="board()"
                class="text-sm text-muted-foreground hover:underline"
                >Back to board</Link
            >
            <Button as-child size="sm" class="ml-auto">
                <Link :href="create()">Add job</Link>
            </Button>
        </div>

        <div
            v-if="view === 'board'"
            class="flex flex-1 gap-3 overflow-x-auto pb-2"
        >
            <section
                v-for="(title, key) in laneTitles"
                :key="key"
                class="flex w-64 shrink-0 flex-col gap-2 rounded-lg bg-muted/50 p-2"
            >
                <h2 class="px-1 text-sm font-medium">
                    {{ title }}
                    <span class="text-muted-foreground"
                        >({{ lanes[key]?.length ?? 0 }})</span
                    >
                </h2>
                <VueDraggable
                    v-model="lanes[key]"
                    group="jobs"
                    :animation="150"
                    class="flex min-h-24 flex-1 flex-col gap-2"
                    @add="(e: { newIndex?: number }) => onAdd(key, e)"
                >
                    <JobCard
                        v-for="card in lanes[key]"
                        :key="card.id"
                        :card="card"
                        class="cursor-grab"
                    />
                </VueDraggable>
            </section>
        </div>

        <div v-else class="flex max-w-3xl flex-col gap-3">
            <p v-if="!skipped?.length" class="text-sm text-muted-foreground">
                Nothing was skipped.
            </p>
            <div v-for="card in skipped" :key="card.id" class="grid gap-2">
                <JobCard :card="card" />
                <div class="px-1 text-sm">
                    <span class="font-medium"
                        >Skipped: {{ label(card.skip_reason ?? '') }}.</span
                    >
                    {{ card.eligibility_reason }}
                    <blockquote
                        v-if="card.quote"
                        class="mt-1 border-l-2 pl-2 text-muted-foreground italic"
                    >
                        “{{ card.quote }}”
                    </blockquote>
                </div>
                <div class="flex items-center gap-3 px-1">
                    <Button
                        size="sm"
                        variant="outline"
                        @click="restore(card.id)"
                        >Move to inbox</Button
                    >
                    <label
                        v-if="card.company"
                        class="flex items-center gap-2 text-sm"
                    >
                        <input v-model="recordFact[card.id]" type="checkbox" />
                        {{ card.company }} can hire me
                    </label>
                </div>
            </div>
        </div>
    </div>

    <Dialog :open="closing !== null" @update:open="cancelClose">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Why is this job closed?</DialogTitle>
                <DialogDescription
                    >Pick a reason; cancel puts the card
                    back.</DialogDescription
                >
            </DialogHeader>
            <div class="flex flex-wrap gap-2">
                <Button
                    v-for="reason in closedReasons"
                    :key="reason"
                    variant="outline"
                    @click="close(reason)"
                >
                    {{ label(reason) }}
                </Button>
            </div>
            <DialogFooter>
                <Button variant="ghost" @click="cancelClose(false)"
                    >Cancel</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
