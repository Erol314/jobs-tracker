<script setup lang="ts">
import { computed } from 'vue';
import type { KeywordPreview } from '@/composables/useKeywordPreview';

// One line under the keyword fields: what the draft keywords would keep of the jobs found lately.
const props = defineProps<{ now?: KeywordPreview; before?: KeywordPreview }>();

const change = computed(() => {
    const diff =
        props.now && props.before ? props.now.kept - props.before.kept : 0;

    return diff > 0 ? `${diff} more` : diff < 0 ? `${-diff} fewer` : '';
});
</script>

<template>
    <div
        v-if="now"
        class="grid gap-1 rounded-md bg-muted/50 px-3 py-2 text-xs text-muted-foreground"
        data-test="keyword-preview"
        aria-live="polite"
    >
        <template v-if="now.total">
            <p>
                Of the {{ now.total }} jobs found in the last
                {{ now.days }} days:
                <span class="font-medium text-foreground"
                    >{{ now.kept }} still match</span
                ><template v-if="change"> ({{ change }} than saved)</template> ·
                {{ now.must_not }} skipped by a must-not keyword ·
                {{ now.no_must_have }} mention no must-have keyword.
            </p>
            <p>A new must-have keyword can add jobs only at the next search.</p>
        </template>
        <p v-else>
            No jobs found in the last {{ now.days }} days to try the keywords
            on.
        </p>
    </div>
</template>
