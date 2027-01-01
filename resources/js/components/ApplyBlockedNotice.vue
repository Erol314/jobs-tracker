<script setup lang="ts">
import { TriangleAlert } from '@lucide/vue';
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
    <Alert data-test="apply-blocked">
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
            <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1">
                <a
                    v-for="s in block.elsewhere"
                    :key="s.url"
                    :href="s.url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="font-medium underline"
                    >Open it on {{ s.source }}</a
                >
                <a
                    :href="block.search_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="font-medium underline"
                    >Find the company's own posting</a
                >
            </div>
        </AlertDescription>
    </Alert>
</template>
