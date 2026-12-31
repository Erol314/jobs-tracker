<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { useClipboard } from '@vueuse/core';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import ModelPicker from '@/components/ModelPicker.vue';
import type { ClaudeModel } from '@/components/ModelPicker.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    checkWaiting,
    edit,
    refreshModels,
    update,
} from '@/routes/claude-settings';

const props = defineProps<{
    settings: {
        has_api_key: boolean;
        default_model: string;
        recheck_model: string;
        max_assessments_per_day: number;
        assessment_mode: 'api' | 'claude_code';
        claude_cli_path: string | null;
        auto_check_new_jobs: boolean;
        batch_checks: boolean;
        claude_code_batch_size: number;
    };
    models: { live: boolean; models: ClaudeModel[] };
    waiting: number;
    mcpCommand: string;
    claudeCli: string | null;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Claude settings', href: edit() }] },
});

const form = useForm({
    claude_api_key: '',
    default_model: props.settings.default_model,
    recheck_model: props.settings.recheck_model,
    max_assessments_per_day: props.settings.max_assessments_per_day,
    assessment_mode: props.settings.assessment_mode,
    claude_cli_path: props.settings.claude_cli_path ?? '',
    auto_check_new_jobs: props.settings.auto_check_new_jobs,
    batch_checks: props.settings.batch_checks,
    claude_code_batch_size: props.settings.claude_code_batch_size,
});

const modes = [
    {
        value: 'claude_code',
        title: 'Claude Code on this computer',
        text: 'Uses your Claude subscription, no API key. Jobs you add by hand are checked at once; found jobs wait until you press "Check now".',
    },
    {
        value: 'api',
        title: 'API key, automatically',
        text: 'Every new job is checked within seconds. Pay-as-you-go: about $0.002 per job with Haiku.',
    },
] as const;
const { copy: copyText, copied } = useClipboard({ copiedDuring: 2000 });
const copy = () => copyText(props.mcpCommand);

const checkAll = () =>
    router.post(checkWaiting().url, {}, { preserveScroll: true });

const refreshing = ref(false);
const refresh = () =>
    router.post(
        refreshModels().url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            only: ['models'],
            onStart: () => (refreshing.value = true),
            onFinish: () => (refreshing.value = false),
        },
    );

const submit = () =>
    form.submit(update(), { onSuccess: () => form.reset('claude_api_key') });
</script>

<template>
    <Head title="Claude settings" />

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            title="Claude"
            description="Claude reads every job and judges whether you can be hired for it and how well it fits."
        />

        <form class="space-y-6" @submit.prevent="submit">
            <fieldset class="grid gap-2">
                <legend class="mb-2 text-sm font-medium">
                    How jobs get checked
                </legend>
                <label
                    v-for="m in modes"
                    :key="m.value"
                    class="flex cursor-pointer gap-3 rounded-md border bg-card p-3 text-sm has-[:checked]:border-primary"
                >
                    <input
                        v-model="form.assessment_mode"
                        type="radio"
                        name="assessment_mode"
                        :value="m.value"
                        class="mt-1"
                    />
                    <span>
                        <span class="font-medium">{{ m.title }}</span>
                        <span class="block text-muted-foreground">{{
                            m.text
                        }}</span>
                    </span>
                </label>
                <InputError :message="form.errors.assessment_mode" />
            </fieldset>

            <div
                v-if="form.assessment_mode === 'claude_code'"
                class="grid gap-3 rounded-md bg-muted p-4 text-sm"
            >
                <label class="flex items-start gap-2">
                    <input
                        v-model="form.auto_check_new_jobs"
                        type="checkbox"
                        class="mt-0.5"
                    />
                    <span
                        >Check jobs I add by hand right away
                        <span class="block text-muted-foreground"
                            >Starts Claude Code in the background as soon as you
                            add a job.</span
                        ></span
                    >
                </label>
                <div class="grid gap-1">
                    <Label for="claude_cli_path">Claude Code program</Label>
                    <Input
                        id="claude_cli_path"
                        v-model="form.claude_cli_path"
                        class="bg-background font-mono text-xs"
                        :placeholder="claudeCli ?? '/path/to/claude'"
                    />
                    <p
                        v-if="claudeCli"
                        class="text-xs break-all text-muted-foreground"
                    >
                        Using {{ claudeCli }}.
                        <template v-if="!form.claude_cli_path"
                            >Found by itself; leave empty unless it picks the
                            wrong one.</template
                        >
                    </p>
                    <p v-else class="text-xs text-danger">
                        Claude Code was not found. Install it, or enter the full
                        path to the <code class="font-mono">claude</code>
                        program.
                    </p>
                    <InputError :message="form.errors.claude_cli_path" />
                </div>
                <div class="grid gap-1">
                    <Label for="claude_code_batch_size">Jobs per run</Label>
                    <Input
                        id="claude_code_batch_size"
                        v-model="form.claude_code_batch_size"
                        type="number"
                        min="1"
                        max="50"
                        class="w-24 bg-background"
                    />
                    <p class="text-xs text-muted-foreground">
                        Claude Code checks waiting jobs in runs of this many, 1
                        to 50. Bigger is a little cheaper; smaller keeps each
                        check more reliable.
                    </p>
                    <InputError :message="form.errors.claude_code_batch_size" />
                </div>
                <div v-if="waiting" class="flex items-center gap-3">
                    <Button type="button" size="sm" @click="checkAll"
                        >Check {{ waiting }} waiting job(s) now</Button
                    >
                </div>
                <p class="font-medium">
                    To check from a Claude Code chat instead, set up once in a
                    terminal:
                </p>
                <div class="flex items-start gap-2">
                    <code
                        class="flex-1 rounded bg-background px-2 py-1 font-mono text-xs break-all"
                        >{{ mcpCommand }}</code
                    >
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="copy"
                        >{{ copied ? 'Copied' : 'Copy' }}</Button
                    >
                </div>
                <p>
                    Then start <code class="font-mono">claude</code> in any
                    folder and type
                    <code class="font-mono"
                        >/mcp__jobs-tracker__check-jobs</code
                    >
                    (or just ask: "check my waiting jobs").
                </p>
                <p class="text-muted-foreground">
                    {{ waiting }} job(s) waiting now. Checks count against your
                    subscription's usage limits.
                </p>
            </div>
            <p v-else-if="waiting" class="text-sm text-muted-foreground">
                {{ waiting }} job(s) waiting for Claude Code will be sent to the
                API when you save with a key.
            </p>

            <div class="grid gap-2">
                <Label for="claude_api_key">API key</Label>
                <Input
                    id="claude_api_key"
                    v-model="form.claude_api_key"
                    type="password"
                    autocomplete="off"
                    :placeholder="
                        props.settings.has_api_key
                            ? 'A key is saved. Leave empty to keep it.'
                            : 'sk-ant-...'
                    "
                />
                <p class="text-xs text-muted-foreground">
                    Only for the API mode. From console.anthropic.com → API
                    keys. Stored encrypted and never shown again.
                </p>
                <InputError :message="form.errors.claude_api_key" />
            </div>
            <div class="grid grid-cols-1 gap-2">
                <Label for="default_model">Model for every job</Label>
                <ModelPicker
                    id="default_model"
                    v-model="form.default_model"
                    :models="models.models"
                    :live="models.live"
                />
                <InputError :message="form.errors.default_model" />
            </div>
            <div class="grid grid-cols-1 gap-2">
                <Label for="recheck_model">Model for "re-check"</Label>
                <ModelPicker
                    id="recheck_model"
                    v-model="form.recheck_model"
                    :models="models.models"
                    :live="models.live"
                />
                <InputError :message="form.errors.recheck_model" />
            </div>
            <p class="-mt-3 text-xs text-muted-foreground">
                <template v-if="models.live"
                    >Anthropic's current list for your API key, refreshed daily.
                    <button
                        type="button"
                        class="underline"
                        :disabled="refreshing"
                        @click="refresh"
                    >
                        {{ refreshing ? 'Refreshing…' : 'Refresh now' }}
                    </button></template
                >
                <template v-else
                    >The app's built-in list. With an API key saved, the list
                    comes from Anthropic and follows new and retired models by
                    itself.</template
                >
            </p>
            <div class="grid gap-2">
                <Label for="max_assessments_per_day"
                    >Maximum assessments per day</Label
                >
                <Input
                    id="max_assessments_per_day"
                    v-model="form.max_assessments_per_day"
                    type="number"
                    min="1"
                    max="5000"
                />
                <InputError :message="form.errors.max_assessments_per_day" />
            </div>
            <label
                v-if="form.assessment_mode === 'api'"
                class="flex items-start gap-2 text-sm"
                data-test="batch-checks"
            >
                <input
                    v-model="form.batch_checks"
                    type="checkbox"
                    class="mt-0.5"
                />
                <span
                    >Cheaper, slower checks for found jobs
                    <span class="block text-muted-foreground"
                        >Jobs the search finds and bulk re-checks go to
                        Anthropic in one batch, at about half the price; the
                        answers come back within 24 hours, usually much sooner.
                        Jobs you add or re-check by hand are still checked at
                        once.</span
                    ></span
                >
            </label>
            <Button :disabled="form.processing">Save</Button>
        </form>
    </div>
</template>
