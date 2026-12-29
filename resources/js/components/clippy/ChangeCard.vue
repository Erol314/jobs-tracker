<script setup lang="ts">
import { ref } from 'vue';
import ChangeCode from '@/components/clippy/ChangeCode.vue';
import { Button } from '@/components/ui/button';
import { switchPageChange } from '@/composables/usePageChanges';
import type { PageChange } from '@/lib/pageApp';
import { placeOf } from '@/lib/pageApp';

/** Under Clippy's answer: what he changed, with the way back and the code he wrote. */
const props = defineProps<{ change: PageChange }>();
const emit = defineEmits<{ run: []; switched: []; failed: [unknown] }>();
const busy = ref(false);
const code = ref(false);

const flip = async () => {
    busy.value = true;
    try {
        await switchPageChange(props.change, !props.change.enabled);
        emit('switched');
    } catch (error) {
        emit('failed', error);
    } finally {
        busy.value = false;
    }
};
</script>

<template>
    <div
        class="grid gap-2 self-stretch rounded-lg border bg-card px-3 py-2 text-card-foreground"
        data-slot="clippy-change"
        data-test="clippy-change"
    >
        <p class="min-w-0 break-words">
            <span class="font-medium">{{ change.title }}</span>
            <span class="block text-xs text-muted-foreground">{{
                change.once
                    ? change.ran
                        ? 'Done once'
                        : 'Not run yet'
                    : `${change.enabled ? 'On' : 'Switched off'}, ${placeOf(change)}`
            }}</span>
        </p>
        <div class="flex flex-wrap gap-2">
            <Button
                v-if="change.once"
                variant="outline"
                size="sm"
                data-test="clippy-run"
                @click="emit('run')"
                >{{ change.ran ? 'Run again' : 'Run' }}</Button
            >
            <Button
                v-else
                variant="outline"
                size="sm"
                :disabled="busy"
                data-test="clippy-undo"
                @click="flip"
                >{{ change.enabled ? 'Undo' : 'Bring it back' }}</Button
            >
            <Button
                variant="ghost"
                size="sm"
                :aria-expanded="code"
                @click="code = !code"
                >{{ code ? 'Hide code' : 'Show code' }}</Button
            >
        </div>
        <ChangeCode v-if="code" :change="change" class="max-h-48" />
    </div>
</template>
