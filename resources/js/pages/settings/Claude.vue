<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit, update } from '@/routes/claude-settings';

const props = defineProps<{
    settings: {
        has_api_key: boolean;
        default_model: string;
        recheck_model: string;
        max_assessments_per_day: number;
        assessment_mode: 'api' | 'claude_code';
    };
    waiting: number;
    mcpCommand: string;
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
});

const modes = [
    {
        value: 'claude_code',
        title: 'Claude Code, when I ask',
        text: 'Uses your Claude subscription. New jobs wait until you run the check in Claude Code.',
    },
    {
        value: 'api',
        title: 'API key, automatically',
        text: 'Every new job is checked within seconds. Pay-as-you-go: about $0.002 per job with Haiku.',
    },
] as const;
const copied = ref(false);
const copy = async () => {
    await navigator.clipboard.writeText(props.mcpCommand);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
};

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
                    class="flex cursor-pointer gap-3 rounded-md border p-3 text-sm has-[:checked]:border-primary"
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
                <p class="font-medium">
                    Set up once, in a terminal with Claude Code installed:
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
                    Then, whenever jobs are waiting, start
                    <code class="font-mono">claude</code> in any folder and type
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
            <div class="grid gap-2">
                <Label for="default_model">Model for every job</Label>
                <Input id="default_model" v-model="form.default_model" />
                <InputError :message="form.errors.default_model" />
            </div>
            <div class="grid gap-2">
                <Label for="recheck_model">Model for "re-check"</Label>
                <Input id="recheck_model" v-model="form.recheck_model" />
                <InputError :message="form.errors.recheck_model" />
            </div>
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
            <Button :disabled="form.processing">Save</Button>
        </form>
    </div>
</template>
