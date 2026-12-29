<script setup lang="ts">
import { onMounted, useId, useTemplateRef, watch } from 'vue';

const props = defineProps<{
    message?: string;
}>();

const id = useId();
const box = useTemplateRef<HTMLElement>('box');
const FIELD = 'input, textarea, select, [role=combobox]';

/** The field this is about: the nearest one before it. */
const field = () => {
    let el = box.value?.previousElementSibling;
    for (; el; el = el.previousElementSibling) {
        const found = el.matches(FIELD) ? el : el.querySelector(FIELD);
        if (found) return found;
    }

    return null;
};
// Ties the two together, for screen readers and for the red frame around the field.
const mark = () => {
    const el = field();
    if (!el) return;
    if (props.message) {
        el.setAttribute('aria-invalid', 'true');
        el.setAttribute('aria-describedby', id);
    } else if (el.getAttribute('aria-describedby') === id) {
        el.removeAttribute('aria-invalid');
        el.removeAttribute('aria-describedby');
    }
};
onMounted(() => props.message && mark());
watch(() => props.message, mark, { flush: 'post' });
</script>

<template>
    <div v-show="message" :id="id" ref="box">
        <p class="text-sm text-danger">
            {{ message }}
        </p>
    </div>
</template>
