<script setup lang="ts">
import CopyValue from '@/components/CopyValue.vue';

/** Where a code is when the app cannot send email, step by step: without it, the code screen looks like a dead end. */
const FIND = 'grep "the code for" storage/logs/laravel.log | tail -1';
const HOW =
    'https://github.com/Erol314/jobs-tracker#getting-the-codes-by-email';
</script>

<template>
    <div
        class="rounded-md border bg-muted/40 p-4 text-sm text-muted-foreground"
    >
        <p class="font-medium text-foreground">Where is my code?</p>
        <ol class="mt-2 list-decimal space-y-2 pl-5">
            <li>
                In the terminal where the app runs (<code>composer dev</code>),
                in a line that says "Jobs Tracker: the code for …".
            </li>
            <li>
                Closed that window? Run this in the app's folder:
                <CopyValue :value="FIND" />
            </li>
            <li>
                To get codes by email from now on, fill in the
                <code>MAIL_</code> lines of <code>.env</code>:
                <a
                    :href="HOW"
                    target="_blank"
                    rel="noopener"
                    class="underline underline-offset-4"
                    >how</a
                >.
            </li>
        </ol>
    </div>
</template>
