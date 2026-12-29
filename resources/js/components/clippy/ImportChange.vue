<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Upload } from '@lucide/vue';
import { ref, useTemplateRef } from 'vue';
import { toast } from 'vue-sonner';
import ChangeCode from '@/components/clippy/ChangeCode.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { SharedChange } from '@/lib/changeFile';
import { readChange } from '@/lib/changeFile';
import { placeOf } from '@/lib/pageApp';
import { store } from '@/routes/page-changes';

/** Adds a script someone else exported: first its code is shown, then it is added switched off. */
const BIGGEST = 500_000;

const input = useTemplateRef('input');
const open = ref(false);
const script = ref<SharedChange | null>(null);
const problem = ref('');
const busy = ref(false);

const read = async () => {
    const file = input.value?.files?.[0];
    if (!file) return;
    try {
        if (file.size > BIGGEST) {
            throw new Error('This file is too big to be a script.');
        }
        script.value = readChange(await file.text());
        problem.value = '';
        open.value = true;
    } catch (error) {
        toast.error(
            error instanceof Error ? error.message : 'Cannot read this file.',
        );
    } finally {
        if (input.value) input.value.value = ''; // the same file can be chosen again
    }
};
const add = () =>
    router.post(store().url, script.value!, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => (busy.value = true),
        onFinish: () => (busy.value = false),
        onError: (errors) =>
            (problem.value = Object.values(errors)[0] ?? 'It was not added.'),
        onSuccess: () => {
            open.value = false;
            toast.success(
                'Added. Switch it on in the list when you are ready.',
            );
        },
    });
</script>

<template>
    <Button
        variant="outline"
        size="sm"
        data-test="import-change"
        @click="input?.click()"
        ><Upload />Import a script</Button
    >
    <input
        ref="input"
        type="file"
        accept=".json,application/json"
        class="hidden"
        aria-label="Script file"
        data-test="import-file"
        @change="read"
    />
    <Dialog v-model:open="open">
        <DialogContent data-test="import-dialog">
            <DialogHeader>
                <DialogTitle class="wrap-anywhere"
                    >Add “{{ script?.title }}”?</DialogTitle
                >
                <DialogDescription v-if="script"
                    >Runs {{ placeOf(script) }}. It is added switched
                    off.</DialogDescription
                >
            </DialogHeader>
            <p
                class="rounded-md border border-warning/40 bg-warning-soft px-3 py-2 text-sm text-warning"
            >
                A script acts as you in this app. A bad one can read your jobs,
                CV and replies, send them elsewhere or spend your Claude tokens.
                Add it only if you trust the person who gave it to you.
            </p>
            <ChangeCode v-if="script" :change="script" />
            <p v-if="problem" class="text-sm text-danger" role="alert">
                {{ problem }}
            </p>
            <DialogFooter class="gap-2">
                <Button variant="secondary" @click="open = false"
                    >Cancel</Button
                >
                <Button :disabled="busy" data-test="import-confirm" @click="add"
                    >Add, switched off</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
