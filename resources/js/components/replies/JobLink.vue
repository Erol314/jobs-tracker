<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import BoardLogo from '@/components/sources/BoardLogo.vue';
import type { ReplyRow } from '@/composables/useReplies';
import { linkClass } from '@/composables/useSources';
import { show as showJob } from '@/routes/jobs';

// The job a reply is about, in the link colour, with the logo of the board it came from.
defineProps<{ job: NonNullable<ReplyRow['job']>; withCompany?: boolean }>();
</script>

<template>
    <span class="inline-flex min-w-0 items-center gap-1.5">
        <BoardLogo
            :board-key="job.source"
            :name="job.source_name"
            size="size-5 rounded-md"
            :title="`Found on ${job.source_name}`"
        />
        <Link
            :href="showJob(job.id)"
            class="truncate"
            :class="linkClass"
            data-test="reply-job-link"
            >{{ job.title
            }}<template v-if="withCompany">
                at {{ job.company }}</template
            ></Link
        >
    </span>
</template>
