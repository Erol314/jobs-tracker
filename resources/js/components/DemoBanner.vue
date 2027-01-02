<script setup lang="ts">
// Shown on every page of the public demo (DEMO_MODE, App\Demo\Demo): what is real and where to get the real thing.
import { usePage } from '@inertiajs/vue3';

const page = usePage();
</script>

<template>
    <p
        v-if="page.props.demo"
        class="border-b bg-muted px-4 py-1.5 text-center text-xs text-muted-foreground"
        data-test="demo-banner"
    >
        Demo: made-up jobs, and answers made up by simple rules instead of
        Claude. Nothing leaves this page.
        <a
            href="https://github.com/Erol314/jobs-tracker#getting-started"
            class="font-medium text-foreground underline underline-offset-2"
            target="_blank"
            rel="noopener"
            >Run your own</a
        >
    </p>
</template>
