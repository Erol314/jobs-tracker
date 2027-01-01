<script setup lang="ts">
// With a better place to apply (block.elsewhere, best first), the job page's "Open posting" already goes there:
// one quiet line says why. Without one, a warning with a web search for the company's own posting.
import { Info, TriangleAlert } from '@lucide/vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

export type ApplyBlocked = {
    board: string;
    countries: string[];
    elsewhere: { source: string; url: string }[];
    search_url: string;
};

defineProps<{ block: ApplyBlocked }>();
</script>

<template>
    <p
        v-if="block.elsewhere[0]"
        class="flex items-center gap-2 text-sm text-muted-foreground"
        data-test="apply-blocked"
    >
        <Info class="size-4 shrink-0" />
        <span
            >{{ block.board }} lists this job for
            {{ block.countries.join(', ') }} only and would refuse you at its
            Apply button, so "Open posting" goes to
            {{ block.elsewhere[0].source }} instead.</span
        >
    </p>
    <Alert v-else data-test="apply-blocked">
        <TriangleAlert />
        <AlertTitle
            >{{ block.board }} will refuse you at its Apply button</AlertTitle
        >
        <AlertDescription>
            <p>
                It lists this job for {{ block.countries.join(', ') }} only, and
                lets only people with a work permit there apply. Its country
                labels are often narrower than the company's own posting, so
                apply on the company's site instead.
            </p>
            <a
                :href="block.search_url"
                target="_blank"
                rel="noopener noreferrer"
                class="mt-1 font-medium underline"
                >Find the company's own posting</a
            >
        </AlertDescription>
    </Alert>
</template>
