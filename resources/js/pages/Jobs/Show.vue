<script setup lang="ts">
defineProps<{
    job: { id: number; title: string | null; description: string };
}>();
</script>

<template>
    <div class="p-4">{{ job.title ?? 'Job' }}</div>
</template>
