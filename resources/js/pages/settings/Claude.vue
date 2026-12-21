<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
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
    };
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Claude settings', href: edit() }] },
});

const form = useForm({
    claude_api_key: '',
    default_model: props.settings.default_model,
    recheck_model: props.settings.recheck_model,
    max_assessments_per_day: props.settings.max_assessments_per_day,
});

const submit = () =>
    form.submit(update(), { onSuccess: () => form.reset('claude_api_key') });
</script>

<template>
    <Head title="Claude settings" />

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            title="Claude"
            description="Your own Claude API key pays for the job assessments. It is stored encrypted and never shown again."
        />

        <form class="space-y-6" @submit.prevent="submit">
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
