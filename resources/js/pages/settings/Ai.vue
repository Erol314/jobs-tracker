<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import ModelPicker from '@/components/ModelPicker.vue';
import type { AiModel } from '@/components/ModelPicker.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    checkWaiting,
    edit,
    refreshModels,
    update,
} from '@/routes/ai-settings';
import {
    destroy,
    store,
    update as updateProvider,
} from '@/routes/ai-settings/providers';

type ProviderType = 'anthropic' | 'openai_compatible' | 'antigravity_cli';

type ProviderRow = {
    id: number;
    name: string;
    type: ProviderType;
    base_url: string | null;
    has_api_key: boolean;
    is_local: boolean;
    is_configured: boolean;
    default_model: string;
    recheck_model: string | null;
};

type Preset = {
    name: string;
    type: ProviderType;
    base_url: string | null;
    default_model: string;
    recheck_model: string | null;
};

const props = defineProps<{
    settings: {
        active_provider_id: number | null;
        default_model: string;
        recheck_model: string;
        max_assessments_per_day: number;
        assessment_mode: 'api' | 'agent_cli';
        claude_cli_path: string | null;
        agy_cli_path: string | null;
        auto_check_new_jobs: boolean;
        claude_code_batch_size: number;
    };
    providers: ProviderRow[];
    presets: Record<string, Preset>;
    models: { live: boolean; models: AiModel[] };
    waiting: number;
    mcpCommand: string;
    claudeCli: string | null;
    agyCli: string | null;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'AI settings', href: edit() }] },
});

const form = useForm({
    active_provider_id: props.settings.active_provider_id,
    default_model: props.settings.default_model,
    recheck_model: props.settings.recheck_model,
    max_assessments_per_day: props.settings.max_assessments_per_day,
    assessment_mode: props.settings.assessment_mode,
    claude_cli_path: props.settings.claude_cli_path ?? '',
    agy_cli_path: props.settings.agy_cli_path ?? '',
    auto_check_new_jobs: props.settings.auto_check_new_jobs,
    claude_code_batch_size: props.settings.claude_code_batch_size,
});

const typeLabel = (type: ProviderType) => {
    if (type === 'anthropic') {
        return 'Anthropic';
    }
    if (type === 'antigravity_cli') {
        return 'Antigravity CLI';
    }

    return 'OpenAI-compatible';
};

const hasAntigravityProvider = computed(() =>
    props.providers.some((p) => p.type === 'antigravity_cli'),
);

const activeProvider = computed(() =>
    props.providers.find((p) => p.id === form.active_provider_id),
);

const modes = [
    {
        value: 'agent_cli',
        title: 'Claude Code on this computer',
        text: 'Uses your subscription, no API key. Manual jobs run at once; found jobs wait until "Check now".',
    },
    {
        value: 'api',
        title: 'API provider, automatically',
        text: 'Every new job is checked within seconds using your active AI provider below.',
    },
] as const;

const editingProviderId = ref<number | 'new' | null>(null);
const providerForm = useForm({
    name: '',
    type: 'openai_compatible' as ProviderType,
    base_url: '',
    api_key: '',
    default_model: '',
    recheck_model: '',
    set_active: true,
});

const openNewProvider = (presetKey?: string) => {
    const preset = presetKey ? props.presets[presetKey] : undefined;
    editingProviderId.value = 'new';
    providerForm.clearErrors();
    providerForm.name = preset?.name ?? '';
    providerForm.type = preset?.type ?? 'openai_compatible';
    providerForm.base_url = preset?.base_url ?? '';
    providerForm.api_key = '';
    providerForm.default_model = preset?.default_model ?? '';
    providerForm.recheck_model = preset?.recheck_model ?? '';
    providerForm.set_active = true;
};

const openEditProvider = (provider: ProviderRow) => {
    editingProviderId.value = provider.id;
    providerForm.clearErrors();
    providerForm.name = provider.name;
    providerForm.type = provider.type;
    providerForm.base_url = provider.base_url ?? '';
    providerForm.api_key = '';
    providerForm.default_model = provider.default_model;
    providerForm.recheck_model = provider.recheck_model ?? '';
    providerForm.set_active = provider.id === form.active_provider_id;
};

const closeProviderForm = () => {
    editingProviderId.value = null;
    providerForm.reset();
};

const saveProvider = () => {
    const action =
        editingProviderId.value === 'new'
            ? store()
            : updateProvider(editingProviderId.value as number);
    providerForm.submit(action, {
        preserveScroll: true,
        onSuccess: () => {
            editingProviderId.value = null;
            providerForm.reset('api_key');
        },
    });
};

const removeProvider = (provider: ProviderRow) => {
    router.delete(destroy(provider.id).url, { preserveScroll: true });
};

const copied = ref(false);
const copy = async () => {
    await navigator.clipboard.writeText(props.mcpCommand);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
};

const checkAll = () =>
    router.post(checkWaiting().url, {}, { preserveScroll: true });

const refreshing = ref(false);
const refresh = () =>
    router.post(
        refreshModels().url,
        { provider_id: form.active_provider_id },
        {
            preserveScroll: true,
            preserveState: true,
            only: ['models'],
            onStart: () => (refreshing.value = true),
            onFinish: () => (refreshing.value = false),
        },
    );

const submit = () => form.submit(update(), { preserveScroll: true });
</script>

<template>
    <Head title="AI settings" />

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            title="AI"
            description="AI reads every job and judges whether you can be hired for it and how well it fits."
        />

        <form class="space-y-6" @submit.prevent="submit">
            <fieldset class="grid gap-2">
                <legend class="mb-2 text-sm font-medium">
                    How jobs get checked
                </legend>
                <label
                    v-for="m in modes"
                    :key="m.value"
                    :class="[
                        'flex cursor-pointer gap-3 rounded-md border bg-card p-3 text-sm',
                        'has-[:checked]:border-primary',
                    ]"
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
                v-if="form.assessment_mode === 'agent_cli'"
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
                        Checks waiting jobs in runs of this many, 1 to 50.
                        Bigger is a little cheaper; smaller keeps each check
                        more reliable.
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
                {{ waiting }} waiting job(s) will be sent to
                {{ activeProvider?.name ?? 'your active provider' }} when you
                save with a configured provider.
            </p>

            <div class="grid gap-2">
                <Label for="default_model">Model for CLI checks</Label>
                <ModelPicker
                    v-if="form.assessment_mode === 'agent_cli'"
                    id="default_model"
                    v-model="form.default_model"
                    :models="models.models"
                    :live="models.live"
                />
                <Input
                    v-else
                    id="default_model"
                    v-model="form.default_model"
                    class="font-mono text-xs"
                />
                <InputError :message="form.errors.default_model" />
            </div>
            <div class="grid gap-2">
                <Label for="recheck_model">Model for CLI "re-check"</Label>
                <ModelPicker
                    v-if="form.assessment_mode === 'agent_cli'"
                    id="recheck_model"
                    v-model="form.recheck_model"
                    :models="models.models"
                    :live="models.live"
                />
                <Input
                    v-else
                    id="recheck_model"
                    v-model="form.recheck_model"
                    class="font-mono text-xs"
                />
                <InputError :message="form.errors.recheck_model" />
            </div>
            <div v-if="hasAntigravityProvider" class="grid gap-1">
                <Label for="agy_cli_path">Antigravity CLI program</Label>
                <Input
                    id="agy_cli_path"
                    v-model="form.agy_cli_path"
                    class="font-mono text-xs"
                    :placeholder="agyCli ?? '/path/to/agy'"
                />
                <p
                    v-if="agyCli"
                    class="text-xs break-all text-muted-foreground"
                >
                    Using {{ agyCli }}.
                    <template v-if="!form.agy_cli_path">
                        Found by itself; leave empty unless it picks the wrong
                        one.
                    </template>
                </p>
                <p v-else class="text-xs text-danger">
                    Antigravity CLI was not found. Install it, or enter the full
                    path to the <code class="font-mono">agy</code> program.
                </p>
                <InputError :message="form.errors.agy_cli_path" />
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

        <section class="space-y-4 border-t pt-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-medium">API providers</h2>
                    <p class="text-sm text-muted-foreground">
                        Add Anthropic, OpenAI-compatible endpoints (OpenAI,
                        Gemini, OpenRouter, Ollama), or local Antigravity CLI.
                    </p>
                </div>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    @click="openNewProvider()"
                    >Add provider</Button
                >
            </div>

            <div class="flex flex-wrap gap-1.5">
                <span class="self-center text-xs text-muted-foreground"
                    >Presets:</span
                >
                <Button
                    v-for="(preset, key) in presets"
                    :key="key"
                    type="button"
                    size="sm"
                    variant="secondary"
                    @click="openNewProvider(String(key))"
                    >{{ preset.name }}</Button
                >
            </div>

            <ul class="divide-y rounded-md border bg-card">
                <li
                    v-for="p in providers"
                    :key="p.id"
                    class="flex flex-wrap items-center gap-3 p-3 text-sm"
                >
                    <input
                        v-model="form.active_provider_id"
                        type="radio"
                        name="active_provider_id"
                        :value="p.id"
                        :aria-label="`Use ${p.name}`"
                    />
                    <div class="min-w-0 flex-1">
                        <p
                            class="flex flex-wrap items-center gap-2 font-medium"
                        >
                            <span>{{ p.name }}</span>
                            <Badge variant="outline">{{
                                typeLabel(p.type)
                            }}</Badge>
                            <Badge
                                v-if="p.id === settings.active_provider_id"
                                variant="secondary"
                                >Active</Badge
                            >
                            <Badge v-if="p.is_configured" variant="outline"
                                >Ready</Badge
                            >
                            <Badge v-else variant="destructive">{{
                                p.type === 'antigravity_cli'
                                    ? 'Not found'
                                    : 'Needs key'
                            }}</Badge>
                        </p>
                        <p class="truncate text-xs text-muted-foreground">
                            {{ p.default_model
                            }}<template v-if="p.recheck_model">
                                · re-check: {{ p.recheck_model }}</template
                            ><template v-if="p.base_url">
                                · {{ p.base_url }}</template
                            >
                        </p>
                    </div>
                    <div class="flex gap-1">
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            @click="openEditProvider(p)"
                            >Edit</Button
                        >
                        <Button
                            v-if="providers.length > 1"
                            type="button"
                            size="sm"
                            variant="ghost"
                            @click="removeProvider(p)"
                            >Remove</Button
                        >
                    </div>
                </li>
            </ul>

            <p class="text-xs text-muted-foreground">
                <template v-if="models.live"
                    >Model list fetched from
                    {{ activeProvider?.name ?? 'provider' }}, refreshed daily.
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
                    >Configure an API key (or a local URL) to fetch the
                    provider's live model list.</template
                >
            </p>

            <form
                v-if="editingProviderId !== null"
                class="grid gap-3 rounded-md border bg-muted/40 p-4"
                @submit.prevent="saveProvider"
            >
                <h3 class="text-sm font-medium">
                    {{
                        editingProviderId === 'new'
                            ? 'Add provider'
                            : 'Edit provider'
                    }}
                </h3>
                <div class="grid gap-2">
                    <Label for="provider_name">Name</Label>
                    <Input id="provider_name" v-model="providerForm.name" />
                    <InputError :message="providerForm.errors.name" />
                </div>
                <div class="grid gap-2">
                    <Label for="provider_type">Type</Label>
                    <select
                        id="provider_type"
                        v-model="providerForm.type"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                    >
                        <option value="anthropic">Anthropic</option>
                        <option value="openai_compatible">
                            OpenAI-compatible
                        </option>
                        <option value="antigravity_cli">
                            Antigravity CLI (agy)
                        </option>
                    </select>
                    <InputError :message="providerForm.errors.type" />
                </div>
                <div
                    v-if="providerForm.type === 'openai_compatible'"
                    class="grid gap-2"
                >
                    <Label for="provider_base_url">Base URL</Label>
                    <Input
                        id="provider_base_url"
                        v-model="providerForm.base_url"
                        class="font-mono text-xs"
                        placeholder="https://api.openai.com/v1"
                    />
                    <InputError :message="providerForm.errors.base_url" />
                </div>
                <div
                    v-if="providerForm.type !== 'antigravity_cli'"
                    class="grid gap-2"
                >
                    <Label for="provider_api_key">API key</Label>
                    <Input
                        id="provider_api_key"
                        v-model="providerForm.api_key"
                        type="password"
                        autocomplete="off"
                        :placeholder="
                            editingProviderId === 'new'
                                ? 'Optional for local Ollama / LM Studio'
                                : 'Leave empty to keep the saved key'
                        "
                    />
                    <p class="text-xs text-muted-foreground">
                        Stored encrypted and never shown again.
                    </p>
                    <InputError :message="providerForm.errors.api_key" />
                </div>
                <p v-else class="text-xs text-muted-foreground">
                    Uses your local <code class="font-mono">agy</code> CLI
                    subscription with all tools disabled (no API key needed).
                </p>
                <div class="grid gap-2">
                    <Label for="provider_default_model">Default model</Label>
                    <ModelPicker
                        v-if="editingProviderId === settings.active_provider_id"
                        id="provider_default_model"
                        v-model="providerForm.default_model"
                        :models="models.models"
                        :live="models.live"
                    />
                    <Input
                        v-else
                        id="provider_default_model"
                        v-model="providerForm.default_model"
                        class="font-mono text-xs"
                    />
                    <InputError :message="providerForm.errors.default_model" />
                </div>
                <div class="grid gap-2">
                    <Label for="provider_recheck_model"
                        >Re-check model (optional)</Label
                    >
                    <ModelPicker
                        v-if="editingProviderId === settings.active_provider_id"
                        id="provider_recheck_model"
                        v-model="providerForm.recheck_model"
                        :models="models.models"
                        :live="models.live"
                    />
                    <Input
                        v-else
                        id="provider_recheck_model"
                        v-model="providerForm.recheck_model"
                        class="font-mono text-xs"
                    />
                    <InputError :message="providerForm.errors.recheck_model" />
                </div>
                <label class="flex items-center gap-2 text-sm">
                    <input v-model="providerForm.set_active" type="checkbox" />
                    Make this the active provider
                </label>
                <div class="flex gap-2">
                    <Button :disabled="providerForm.processing"
                        >Save provider</Button
                    >
                    <Button
                        type="button"
                        variant="outline"
                        @click="closeProviderForm"
                        >Cancel</Button
                    >
                </div>
            </form>
        </section>
    </div>
</template>
