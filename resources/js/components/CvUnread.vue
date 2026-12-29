<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { CircleAlert, Clock, Sparkles } from '@lucide/vue';
import { ref } from 'vue';
import CopyValue from '@/components/CopyValue.vue';
import ProgressBar from '@/components/ProgressBar.vue';
import { Button } from '@/components/ui/button';
import { edit as editClaude } from '@/routes/claude-settings';
import { read } from '@/routes/cv';

/** Why Claude has not read this CV yet (App\\Models\\CvVersion::unread), and what to do about it. */
export type Unread = {
    state:
        | 'claude_code'
        | 'no_key'
        | 'paused'
        | 'failed'
        | 'reading'
        | 'unread';
    error: string | null;
};
const props = defineProps<{ cvId: number; unread: Unread }>();

const asking = ref(false);
const readNow = () =>
    router.post(
        read(props.cvId).url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => (asking.value = true),
            onFinish: () => (asking.value = false),
        },
    );
</script>

<template>
    <div class="grid justify-items-start gap-2 text-sm" data-test="cv-unread">
        <template v-if="unread.state === 'reading'">
            <p class="text-muted-foreground">
                Claude is reading this CV. What it finds appears here by itself.
            </p>
            <ProgressBar
                :percent="null"
                label="Claude is reading this CV"
                class="w-full"
            />
        </template>
        <p v-else-if="unread.state === 'claude_code'">
            Claude has not read this CV yet. It does so at the next job check,
            or when you run this in Claude Code:
            <CopyValue value="/mcp__jobs-tracker__extract-cv" />
        </p>
        <p v-else-if="unread.state === 'no_key'">
            Claude has not read this CV yet: it needs an API key.
            <Link :href="editClaude()" class="underline"
                >Add one in Settings → Claude</Link
            >
        </p>
        <p
            v-else-if="unread.state === 'paused'"
            class="flex items-start gap-2 text-warning"
        >
            <Clock class="mt-0.5 size-4 shrink-0" />AI use is paused. Claude
            reads this CV once you resume it.
        </p>
        <template v-else>
            <p v-if="unread.error" class="flex items-start gap-2 text-danger">
                <CircleAlert class="mt-0.5 size-4 shrink-0" /><span
                    >Claude could not read this CV. {{ unread.error }}</span
                >
            </p>
            <p v-else class="text-muted-foreground">
                Claude has not read this CV yet.
            </p>
            <Button
                type="button"
                size="sm"
                variant="outline"
                :disabled="asking"
                data-test="read-cv"
                @click="readNow"
                ><Sparkles />{{
                    unread.error ? 'Try again' : 'Read it now'
                }}</Button
            >
        </template>
    </div>
</template>
