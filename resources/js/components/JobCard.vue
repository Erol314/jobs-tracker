<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Check, ExternalLink, Undo2, X, Zap } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import HighlightText from '@/components/HighlightText.vue';
import StepPicker from '@/components/StepPicker.vue';
import {
    eligibilityClass,
    reasonClass,
    reasonLabel,
    stageLabel,
} from '@/lib/stages';
import { show, undoMove } from '@/routes/jobs';
import { accept, dismiss } from '@/routes/jobs/suggestion';

export type JobCardData = {
    id: number;
    title: string | null;
    company: string | null;
    location?: string | null;
    source?: string | null;
    /** The posting on the board it came from. */
    url?: string | null;
    eligibility: string | null;
    fit_score: number | null;
    remote_policy_type: string | null;
    assessment_status: string | null;
    /** Queued for a Batch API batch: back within 24 hours. */
    assessment_in_batch?: boolean;
    days_in_stage: number;
    step?: string | null;
    closed_reason?: string | null;
    posting_closed: boolean;
    skip_reason: string | null;
    eligibility_reason: string | null;
    quote: string | null;
    reply?: 'waiting' | 'review' | null;
    priority?: boolean;
    ask_them?: boolean;
    /** Notes from the app's rules, such as "stretch role". */
    notes?: string[];
    outside_hours?: boolean;
    distance_km?: number | null;
    /** A stage rule moved the job in the last day; Undo puts it back in `from`. */
    auto_move?: { rule: string; from: string } | null;
    /** A stage rule in Suggest mode proposes this move. */
    suggestion?: {
        stage: string;
        closed_reason: string | null;
        rule: string;
    } | null;
    /** Long in To apply (Settings → Automation). */
    reminder?: boolean;
};

defineProps<{
    card: JobCardData;
    /** Search words to mark in the title and company. */
    highlight?: { title: string[]; company: string[] };
    /** A piece of the description that matched the search, and the words to mark in it. */
    snippet?: { text: string; terms: string[] };
    /** The lane the card sits in; on the board it shows the step picker for stages that have steps. */
    stage?: string;
}>();

const label = (v: string) => v.replaceAll('_', ' ');
const host = (url: string) => {
    try {
        return new URL(url).hostname.replace(/^www\./, '');
    } catch {
        return 'the original site';
    }
};
const post = (route: { url: string; method: 'post' }) =>
    router.visit(route, { preserveScroll: true });
</script>

<template>
    <div
        class="rounded-md border bg-card p-3 text-sm shadow-xs"
        data-test="job-card"
    >
        <div class="flex items-start gap-1">
            <Link
                :href="show(card.id)"
                class="flex-1 font-medium hover:underline"
            >
                <HighlightText
                    :text="card.title ?? 'Untitled job'"
                    :terms="highlight?.title"
                />
            </Link>
            <a
                v-if="card.url"
                :href="card.url"
                target="_blank"
                rel="noopener noreferrer"
                class="-mr-1 shrink-0 rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                :title="`Open on ${host(card.url)}`"
                :aria-label="`Open the posting on ${host(card.url)}`"
                data-test="source-link"
                @pointerdown.stop
                ><ExternalLink class="size-3.5"
            /></a>
        </div>
        <div class="text-muted-foreground">
            <HighlightText
                :text="card.company ?? '—'"
                :terms="highlight?.company"
            />
        </div>
        <p
            v-if="snippet"
            class="mt-1 line-clamp-2 text-xs text-muted-foreground"
            data-test="description-snippet"
        >
            <HighlightText :text="snippet.text" :terms="snippet.terms" />
        </p>
        <div v-if="stage === 'closed' && card.closed_reason" class="mt-2">
            <Badge
                :class="reasonClass[card.closed_reason]"
                :variant="
                    reasonClass[card.closed_reason] ? 'default' : 'secondary'
                "
                class="capitalize"
                data-test="closed-reason"
                >{{ reasonLabel(card.closed_reason) }}</Badge
            >
        </div>
        <div v-else-if="stage" class="mt-2">
            <StepPicker
                :job-id="card.id"
                :stage="stage"
                :step="card.step ?? null"
            />
        </div>
        <div class="mt-2 flex flex-wrap items-center gap-1">
            <Badge
                v-if="card.eligibility"
                :class="eligibilityClass[card.eligibility]"
                data-test="verdict"
                >{{ label(card.eligibility) }}</Badge
            >
            <Badge
                v-if="card.assessment_status === 'failed'"
                variant="destructive"
                >check failed</Badge
            >
            <Badge
                v-else-if="
                    card.assessment_status === 'queued' &&
                    card.assessment_in_batch
                "
                variant="secondary"
                title="Checked in a batch: cheaper, back within 24 hours"
                data-test="in-batch"
                >in a batch</Badge
            >
            <Badge
                v-else-if="card.assessment_status === 'queued'"
                variant="secondary"
                >{{
                    card.eligibility ? 'checking again…' : 'assessing…'
                }}</Badge
            >
            <Badge
                v-else-if="card.assessment_status === 'waiting'"
                variant="secondary"
                >waiting for Claude Code</Badge
            >
            <Badge v-if="card.fit_score !== null" variant="outline"
                >fit {{ card.fit_score }}</Badge
            >
            <Badge v-if="card.remote_policy_type" variant="outline">{{
                label(card.remote_policy_type)
            }}</Badge>
            <Badge
                v-if="
                    card.distance_km !== null && card.distance_km !== undefined
                "
                variant="outline"
                >{{ card.distance_km }} km</Badge
            >
            <Badge
                v-if="card.ask_them"
                variant="outline"
                class="border-warning/60 text-warning"
                title="Remote from another country, and the posting doesn't say how it hires: ask them"
                data-test="ask-them"
                >ask them</Badge
            >
            <Badge
                v-for="note in card.notes ?? []"
                :key="note"
                variant="outline"
                class="border-warning/60 text-warning"
                data-test="rule-note"
                >{{ note }}</Badge
            >
            <Badge
                v-if="card.priority"
                variant="outline"
                class="border-primary text-primary"
                title="In one of your priority countries"
                >priority</Badge
            >
            <Badge
                v-if="card.outside_hours"
                variant="outline"
                class="border-warning/60 text-warning"
                title="Working hours outside your timezone window"
                >outside hours</Badge
            >
            <Badge v-if="card.posting_closed" variant="destructive"
                >posting closed</Badge
            >
            <Badge
                v-if="card.reply === 'review'"
                class="bg-primary text-primary-foreground"
                title="Claude read a reply and suggests a stage change"
                data-test="reply-badge"
                >reply: review</Badge
            >
            <Badge
                v-else-if="card.reply === 'waiting'"
                variant="outline"
                class="border-warning/60 text-warning"
                title="An email that names this company, not read by Claude yet"
                data-test="reply-badge"
                >reply found</Badge
            >
            <Badge
                v-if="card.reminder"
                variant="outline"
                class="border-warning/60 text-warning"
                title="In To apply for a while: send the application or close it"
                data-test="apply-reminder"
                >apply soon</Badge
            >
        </div>
        <div
            v-if="card.suggestion"
            class="mt-2 flex items-center gap-1 rounded-md border border-dashed border-primary/50 px-2 py-1 text-xs"
            data-test="rule-suggestion"
        >
            <span class="flex-1" :title="`Rule: ${card.suggestion.rule}`"
                >Suggested:
                <span class="font-medium">{{
                    stageLabel(card.suggestion.stage)
                }}</span
                ><template v-if="card.suggestion.closed_reason">
                    · {{ reasonLabel(card.suggestion.closed_reason) }}</template
                ></span
            >
            <button
                type="button"
                class="rounded p-0.5 text-primary hover:bg-primary/10"
                aria-label="Accept the suggestion"
                @pointerdown.stop
                @click="post(accept(card.id))"
            >
                <Check class="size-3.5" />
            </button>
            <button
                type="button"
                class="rounded p-0.5 text-muted-foreground hover:bg-muted"
                aria-label="Dismiss the suggestion"
                @pointerdown.stop
                @click="post(dismiss(card.id))"
            >
                <X class="size-3.5" />
            </button>
        </div>
        <div class="mt-1 flex items-center gap-1 text-xs text-muted-foreground">
            <span>{{ card.days_in_stage }}d in stage</span>
            <template v-if="card.auto_move">
                <span
                    class="ml-auto inline-flex items-center gap-0.5 text-primary"
                    :title="`Moved by rule: ${card.auto_move.rule}`"
                    data-test="auto-moved"
                    ><Zap class="size-3" />auto</span
                >
                <button
                    type="button"
                    class="inline-flex items-center gap-0.5 rounded px-1 hover:bg-muted hover:text-foreground"
                    :title="`Back to ${stageLabel(card.auto_move.from)}`"
                    data-test="undo-move"
                    @pointerdown.stop
                    @click="post(undoMove(card.id))"
                >
                    <Undo2 class="size-3" />Undo
                </button>
            </template>
        </div>
    </div>
</template>
