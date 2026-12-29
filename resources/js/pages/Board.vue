<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Info } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { VueDraggable } from 'vue-draggable-plus';
import BoardSearch from '@/components/BoardSearch.vue';
import FirstSteps from '@/components/FirstSteps.vue';
import JobCard from '@/components/JobCard.vue';
import type { JobCardData } from '@/components/JobCard.vue';
import RecheckJobs from '@/components/RecheckJobs.vue';
import type { RecheckSummary } from '@/components/RecheckJobs.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import {
    activeClauses,
    descriptionTerms,
    highlightTerms,
    search,
    serverQuery,
} from '@/lib/boardSearch';
import { reasonLabel, STAGES } from '@/lib/stages';
import type { StageInfo } from '@/lib/stages';
import { board } from '@/routes';
import { checkWaiting } from '@/routes/claude-settings';
import { search as searchRoute } from '@/routes/board';
import { create, override, stage } from '@/routes/jobs';

const props = defineProps<{
    view: 'board' | 'skipped';
    lanes?: Record<string, JobCardData[]>;
    skipped?: JobCardData[];
    skipped_count?: number;
    waiting_count?: number;
    recheck?: RecheckSummary;
    closedReasons: string[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Board', href: board() }] },
});

// Starts Claude Code on every waiting job; results land on the cards as they are saved.
const checkAll = () =>
    router.post(checkWaiting().url, {}, { preserveScroll: true });

const label = (v: string) => v.replaceAll('_', ' ');

// Local copy the drag library can mutate, one lane per stage; refreshed whenever the server sends new props.
// The library only moves cards between the lists, so copying the lists is enough.
type Lane = StageInfo & { cards: JobCardData[] };
const lanes = ref<Lane[]>([]);
// Also called when a move fails: the card goes back to the lane the server has it in.
const putBack = () => {
    lanes.value = STAGES.map((stage) => ({
        ...stage,
        cards: [...(props.lanes?.[stage.key] ?? [])],
    }));
};
watch(() => props.lanes, putBack, { immediate: true });

// Search: cards that do not match are only hidden, never taken out of the lanes, so the drag library's
// indexes (onAdd) stay right while a search is on. The query lives in ?q= so a reload keeps it. On the server there is
// no window: the page's URL gives the same query, so the server's HTML and the browser's match.
const urlQuery = () =>
    new URLSearchParams(
        typeof window === 'undefined'
            ? (usePage().url.split('?')[1] ?? '')
            : window.location.search,
    ).get('q') ?? '';
const query = ref(urlQuery());
watch(query, (q) => {
    const url = new URL(window.location.href);
    if (q) url.searchParams.set('q', q);
    else url.searchParams.delete('q');
    window.history.replaceState(window.history.state, '', url);
});

const cards = computed(() =>
    lanes.value.flatMap((lane) =>
        lane.cards.map((card) => ({ ...card, stage: lane.key })),
    ),
);
const clauses = computed(() => activeClauses(query.value));
const searching = computed(() => clauses.value.length > 0);

// Words of 3+ letters are also looked up in descriptions on the server. Until its answer for the current
// words arrives, the search is local only.
type Match = { id: number; snippet: string };
const serverQ = computed(() => serverQuery(clauses.value));
const serverHits = ref<Map<number, string>>();
let pending: AbortController | undefined;
let timer: ReturnType<typeof setTimeout> | undefined;
watch(
    serverQ,
    (q) => {
        pending?.abort();
        clearTimeout(timer);
        serverHits.value = undefined;
        if (!q) return;
        const controller = (pending = new AbortController());
        timer = setTimeout(async () => {
            try {
                const response = await fetch(
                    searchRoute({ query: { q } }).url,
                    {
                        signal: controller.signal,
                        headers: { Accept: 'application/json' },
                    },
                );
                if (!response.ok) return;
                const { matches } = (await response.json()) as {
                    matches: Match[];
                };
                serverHits.value = new Map(
                    matches.map((m) => [m.id, m.snippet]),
                );
            } catch {
                // Aborted by newer words, or offline: the local search stands.
            }
        }, 200);
    },
    { immediate: true },
);
const hitIds = computed(() =>
    serverHits.value ? new Set(serverHits.value.keys()) : undefined,
);
const result = computed(() => search(cards.value, clauses.value, hitIds.value));
/** A description snippet for a card the server found, when the card itself does not show the word. */
const snippet = (card: JobCardData) => {
    const text = serverHits.value?.get(card.id);
    const terms = text ? descriptionTerms(card, clauses.value) : [];

    return text && terms.length ? { text, terms } : undefined;
};
const visible = computed(() => new Set(result.value.cards.map((c) => c.id)));
const shown = (id: number) => !searching.value || visible.value.has(id);
const laneShown = (lane: Lane) => lane.cards.filter((c) => shown(c.id)).length;
const marks = computed(() =>
    searching.value
        ? {
              title: highlightTerms(clauses.value, 'title'),
              company: highlightTerms(clauses.value, 'company'),
          }
        : undefined,
);

const closing = ref<number | null>(null);
const recordFact = ref<Record<number, boolean>>({});

const moveTo = (id: number, to: string, closedReason?: string) =>
    router.patch(
        stage(id).url,
        { stage: to, closed_reason: closedReason ?? null },
        {
            preserveScroll: true,
            // Not moved after all, so the card must not look as if it was.
            onError: putBack,
            onHttpException: putBack,
            onNetworkError: putBack,
        },
    );

const onAdd = (to: Lane, event: { newIndex?: number }) => {
    const card = to.cards[event.newIndex ?? 0];
    if (!card) return;
    if (to.key === 'closed') {
        closing.value = card.id; // ask for the reason first
    } else {
        moveTo(card.id, to.key);
    }
};

const close = (reason: string) => {
    if (closing.value !== null) moveTo(closing.value, 'closed', reason);
    closing.value = null;
};

const cancelClose = (open: boolean) => {
    if (open || closing.value === null) return;
    closing.value = null;
    putBack(); // the card goes back where it was, without asking the server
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
            <div class="ml-auto flex items-center gap-2">
                <RecheckJobs v-if="recheck" :recheck="recheck" />
                <Button
                    v-if="view === 'board' && waiting_count"
                    size="sm"
                    variant="outline"
                    data-test="check-waiting"
                    @click="checkAll"
                    >Check {{ waiting_count }} waiting</Button
                >
                <Button as-child size="sm">
                    <Link :href="create()">Add job</Link>
                </Button>
            </div>
        </div>

        <FirstSteps
            v-if="
                view === 'board' &&
                cards.length === 0 &&
                (skipped_count ?? 0) === 0
            "
        />
        <BoardSearch
            v-else-if="view === 'board'"
            v-model="query"
            :cards="cards"
        >
            <span
                v-if="searching"
                class="ml-1 text-sm text-muted-foreground"
                data-test="search-summary"
            >
                {{ result.cards.length }} of {{ cards.length }} jobs<template
                    v-if="result.fuzzy && result.cards.length"
                >
                    · no exact match, showing close ones</template
                >
            </span>
        </BoardSearch>

        <div
            v-if="view === 'board'"
            class="flex flex-1 gap-3 overflow-x-auto pb-2"
        >
            <section
                v-for="lane in lanes"
                :key="lane.key"
                :data-test="`lane-${lane.key}`"
                class="flex w-64 shrink-0 flex-col gap-2 rounded-lg bg-muted/50 p-2"
            >
                <h2 class="flex items-center gap-1 px-1 text-sm font-medium">
                    {{ lane.title }}
                    <span class="text-muted-foreground"
                        >({{ searching ? `${laneShown(lane)}/` : ''
                        }}{{ lane.cards.length }})</span
                    >
                    <TooltipProvider :delay-duration="100">
                        <Tooltip>
                            <TooltipTrigger
                                class="ml-auto text-muted-foreground hover:text-foreground"
                                :aria-label="`What ${lane.title} means`"
                                data-test="stage-hint"
                            >
                                <Info class="size-3.5" />
                            </TooltipTrigger>
                            <TooltipContent class="max-w-64">{{
                                lane.hint
                            }}</TooltipContent>
                        </Tooltip>
                    </TooltipProvider>
                </h2>
                <p
                    v-if="searching && !laneShown(lane)"
                    class="px-1 text-xs text-muted-foreground"
                >
                    No matches
                </p>
                <VueDraggable
                    v-model="lane.cards"
                    group="jobs"
                    :animation="150"
                    class="flex min-h-24 flex-1 flex-col gap-2"
                    @add="(e: { newIndex?: number }) => onAdd(lane, e)"
                >
                    <JobCard
                        v-for="card in lane.cards"
                        v-show="shown(card.id)"
                        :key="card.id"
                        :card="card"
                        :highlight="marks"
                        :snippet="snippet(card)"
                        :stage="lane.key"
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
                    class="capitalize"
                    @click="close(reason)"
                >
                    {{ reasonLabel(reason) }}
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
