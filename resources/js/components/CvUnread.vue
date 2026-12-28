<script setup lang="ts">
import { Link, router, usePoll } from '@inertiajs/vue3';
import { CircleAlert, Sparkles } from '@lucide/vue';
import { ref, watch } from 'vue';
import CopyValue from '@/components/CopyValue.vue';
import { Button } from '@/components/ui/button';
import { edit as editClaude } from '@/routes/claude-settings';
import { read } from '@/routes/cv';

/** Why Claude has not read this CV yet (App\\Models\\CvVersion::unread), and what to do about it. */
export type Unread = {
    state: 'claude_code' | 'no_key' | 'failed' | 'reading' | 'unread';
    error: string | null;
};
const props = defineProps<{ cvId: number; unread: Unread }>();

// While Claude reads, the page asks again every few seconds; once it has read the CV, this notice goes away.
const poll = usePoll(3000, {}, { autoStart: false, keepAlive: false });
watch(
    () => props.unread.state === 'reading',
    (on) => (on ? poll.start() : poll.stop()),
    { immediate: true },
);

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
        <p v-if="unread.state === 'reading'" class="text-muted-foreground">
            Claude is reading this CV. What it finds appears here by itself.
        </p>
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
