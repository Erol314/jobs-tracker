<script setup lang="ts">
// With a better place to apply (block.elsewhere, best first), the job page's "Open posting" already goes there:
// one quiet line says why. Without one, a warning with a web search for the company's own posting.
import { Info, TriangleAlert } from '@lucide/vue';
import { computed } from 'vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

export type ApplyBlocked = {
    board: string;
    countries: string[];
    elsewhere: { source: string; url: string; location: string | null }[];
    search_url: string;
};

const props = defineProps<{ block: ApplyBlocked }>();

// The one-line note when "Open posting" already goes somewhere else.
const note = computed(() => {
    const to = props.block.elsewhere[0];
    if (!to) {
        return '';
    }
    const where = to.location
        ? ` ${to.source} lists it as ${to.location}.`
        : '';

    const only = props.block.countries.join(', ');

    return (
        `${props.block.board} lists this job for ${only} only and would refuse you at its Apply button, ` +
        `so "Open posting" goes to ${to.source} instead.${where}`
    );
});
</script>

<template>
    <p
        v-if="block.elsewhere[0]"
        class="flex items-center gap-2 text-sm text-muted-foreground"
        data-test="apply-blocked"
    >
        <Info class="size-4 shrink-0" />
        <span>{{ note }}</span>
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
