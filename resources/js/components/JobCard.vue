<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import HighlightText from '@/components/HighlightText.vue';
import StepPicker from '@/components/StepPicker.vue';
import { reasonClass, reasonLabel } from '@/lib/stages';
import { show } from '@/routes/jobs';

export type JobCardData = {
    id: number;
    title: string | null;
    company: string | null;
    location?: string | null;
    source?: string | null;
    eligibility: string | null;
    fit_score: number | null;
    remote_policy_type: string | null;
    assessment_status: string | null;
    days_in_stage: number;
    step?: string | null;
    closed_reason?: string | null;
    posting_closed: boolean;
    skip_reason: string | null;
    eligibility_reason: string | null;
    quote: string | null;
    reply?: 'waiting' | 'review' | null;
    priority?: boolean;
    outside_hours?: boolean;
    distance_km?: number | null;
};

defineProps<{
    card: JobCardData;
    /** Search words to mark in the title and company. */
    highlight?: { title: string[]; company: string[] };
    /** The lane the card sits in; on the board it shows the step picker for stages that have steps. */
    stage?: string;
}>();

const eligibilityClass: Record<string, string> = {
    eligible: 'bg-green-600 text-white',
    likely: 'bg-lime-500 text-white',
    unclear: 'bg-amber-500 text-white',
    not_eligible: 'bg-red-600 text-white',
};
const label = (v: string) => v.replaceAll('_', ' ');
</script>

<template>
    <div
        class="rounded-md border bg-card p-3 text-sm shadow-xs"
        data-test="job-card"
    >
        <Link :href="show(card.id)" class="font-medium hover:underline">
            <HighlightText
                :text="card.title ?? 'Untitled job'"
                :terms="highlight?.title"
            />
        </Link>
        <div class="text-muted-foreground">
            <HighlightText
                :text="card.company ?? '—'"
                :terms="highlight?.company"
            />
        </div>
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
                v-else-if="card.assessment_status === 'failed'"
                variant="destructive"
                >check failed</Badge
            >
            <Badge
                v-else-if="card.assessment_status === 'queued'"
                variant="secondary"
                >assessing…</Badge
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
                v-if="card.priority"
                variant="outline"
                class="border-primary text-primary"
                title="In one of your priority countries"
                >priority</Badge
            >
            <Badge
                v-if="card.outside_hours"
                variant="outline"
                class="border-amber-500 text-amber-600"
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
                class="border-amber-500 text-amber-600"
                title="An email that names this company, not read by Claude yet"
                data-test="reply-badge"
                >reply found</Badge
            >
        </div>
        <div class="mt-1 text-xs text-muted-foreground">
            {{ card.days_in_stage }}d in stage
        </div>
    </div>
</template>
