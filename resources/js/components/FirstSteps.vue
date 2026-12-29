<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { edit as editClaude } from '@/routes/claude-settings';
import { index as cvIndex } from '@/routes/cv';
import { edit as editJobProfile } from '@/routes/job-profile';
import { create } from '@/routes/jobs';
import { index as sourcesIndex } from '@/routes/sources';

/** What an empty board needs before jobs arrive on it, in the order that works. */
const steps = [
    {
        title: 'Connect Claude',
        text: 'It reads every job for you.',
        href: editClaude(),
    },
    {
        title: 'Upload your CV',
        text: 'Jobs are judged against it.',
        href: cvIndex(),
    },
    {
        title: 'Fill in your job profile',
        text: 'Where you live, how you can be hired, and the keywords to search for.',
        href: editJobProfile(),
    },
    {
        title: 'Fetch jobs',
        text: 'From the job boards, every few hours or at once.',
        href: sourcesIndex(),
    },
];
</script>

<template>
    <section
        class="grid gap-3 rounded-lg border bg-card p-4 text-sm"
        data-test="first-steps"
    >
        <h2 class="font-semibold">No jobs yet. This is how they get here:</h2>
        <ol class="grid list-decimal gap-2 pl-5">
            <li v-for="step in steps" :key="step.title">
                <Link
                    :href="step.href"
                    class="font-medium underline underline-offset-4"
                    >{{ step.title }}</Link
                >
                <span class="block text-muted-foreground">{{ step.text }}</span>
            </li>
        </ol>
        <p class="text-muted-foreground">
            Found a job yourself?
            <Link
                :href="create()"
                class="text-foreground underline underline-offset-4"
                >Add it by hand</Link
            >.
        </p>
    </section>
</template>
