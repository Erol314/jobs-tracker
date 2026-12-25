<script setup lang="ts">
import { computed } from 'vue';
import { highlight } from '@/lib/boardSearch';

const props = defineProps<{ text: string; terms?: string[] }>();

const segments = computed(() =>
    props.terms?.length
        ? highlight(props.text, props.terms)
        : [{ text: props.text, hit: false }],
);
</script>

<template>
    <template v-for="(s, i) in segments" :key="i">
        <mark
            v-if="s.hit"
            class="rounded-xs bg-yellow-200 text-inherit dark:bg-yellow-500/40"
            >{{ s.text }}</mark
        ><template v-else>{{ s.text }}</template>
    </template>
</template>
