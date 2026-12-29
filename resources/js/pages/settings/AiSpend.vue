<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { usage } from '@/routes';
import { edit, update } from '@/routes/ai-spend-settings';

const props = defineProps<{
    budgets: { day: number | null; month: number | null };
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'AI spend', href: edit() }] },
});

const form = useForm({
    budget_day: props.budgets.day?.toString() ?? '',
    budget_month: props.budgets.month?.toString() ?? '',
});

const DESCRIPTION =
    "When Claude's spend reaches a budget, AI use pauses: new work waits and nothing spends tokens. " +
    'A daily pause lifts itself the next day; a monthly one waits for you. Leave a field empty for no limit.';

const save = () => form.put(update().url, { preserveScroll: true });
</script>

<template>
    <Head title="AI spend settings" />

    <div class="flex flex-col space-y-6">
        <Heading variant="small" title="Budgets" :description="DESCRIPTION" />

        <form class="space-y-6" data-test="ai-budgets" @submit.prevent="save">
            <div class="grid gap-2">
                <Label for="budget_day">Daily budget (USD)</Label>
                <Input
                    id="budget_day"
                    v-model="form.budget_day"
                    type="number"
                    min="0.01"
                    step="0.01"
                    placeholder="No limit"
                />
                <InputError :message="form.errors.budget_day" />
            </div>
            <div class="grid gap-2">
                <Label for="budget_month">Monthly budget (USD)</Label>
                <Input
                    id="budget_month"
                    v-model="form.budget_month"
                    type="number"
                    min="0.01"
                    step="0.01"
                    placeholder="No limit"
                />
                <InputError :message="form.errors.budget_month" />
            </div>
            <p class="text-sm text-muted-foreground">
                Costs are estimates at the API's prices, checked before each
                call: calls already under way finish, so a budget can be passed
                by a little. Where the money goes:
                <Link :href="usage()" class="underline underline-offset-2"
                    >Usage</Link
                >.
            </p>
            <Button :disabled="form.processing">Save</Button>
        </form>
    </div>
</template>
