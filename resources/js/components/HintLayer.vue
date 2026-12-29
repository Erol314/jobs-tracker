<script setup lang="ts">
import { defaultDocument, useEventListener } from '@vueuse/core';
import { nextTick, ref, useTemplateRef } from 'vue';

/**
 * One tooltip for every element with a data-hint attribute. A tooltip component per chip would slow down a board with
 * hundreds of cards. The chip carries the same text as aria-description, for screen readers; data-focus-hint is for
 * the keyboard only.
 */
const text = ref('');
const place = ref({ left: '0px', top: '0px' });
const box = useTemplateRef('box');
let timer: ReturnType<typeof setTimeout> | undefined;
let target: Element | null = null;

const hide = () => {
    clearTimeout(timer);
    target = null;
    text.value = '';
};

const show = async (el: HTMLElement) => {
    text.value = el.dataset.hint ?? el.dataset.focusHint ?? '';
    await nextTick();
    if (!box.value || target !== el) return;
    const chip = el.getBoundingClientRect();
    const { width, height } = box.value.getBoundingClientRect();
    const left = Math.min(
        Math.max(8, chip.left + chip.width / 2 - width / 2),
        document.documentElement.clientWidth - width - 8,
    );
    const above = chip.top - height - 6;
    place.value = {
        left: `${left}px`,
        top: `${above > 8 ? above : chip.bottom + 6}px`,
    };
};

const hinted = ({ target }: Event) =>
    target instanceof Element
        ? target.closest<HTMLElement>('[data-hint]')
        : null;

useEventListener(defaultDocument, 'pointerover', (event: PointerEvent) => {
    if (event.pointerType === 'touch') return; // a tap, below
    const el = hinted(event);
    if (el === target) return;
    hide();
    if (!el || event.buttons) return; // not while a card is being dragged
    target = el;
    timer = setTimeout(() => void show(el), 150);
});
useEventListener(defaultDocument, ['pointerdown', 'scroll'], hide, {
    capture: true,
});
// A finger cannot hover: a tap on a chip shows its hint until the next touch.
useEventListener(defaultDocument, 'click', (event: PointerEvent) => {
    const el = event.pointerType === 'touch' ? hinted(event) : null;
    if (!el || el.closest('a, button')) return;
    target = el;
    void show(el);
});
// Reached with the Tab key. A card's link tells what its chips say, so that they need no stop each.
useEventListener(defaultDocument, 'focusin', ({ target: el }: FocusEvent) => {
    hide();
    if (!(el instanceof HTMLElement) || !el.matches(':focus-visible')) return;
    if (!el.matches('[data-hint], [data-focus-hint]')) return;
    target = el;
    timer = setTimeout(() => void show(el), 150);
});
useEventListener(defaultDocument, 'focusout', hide);
useEventListener(defaultDocument, 'keydown', (event: KeyboardEvent) => {
    if (event.key === 'Escape') hide();
});
</script>

<template>
    <div
        v-if="text"
        ref="box"
        role="tooltip"
        data-slot="tooltip-content"
        :class="[
            'pointer-events-none fixed z-50 w-max max-w-64 rounded-md whitespace-pre-line',
            'bg-foreground px-3 py-1.5 text-xs text-background',
        ]"
        :style="place"
    >
        {{ text }}
    </div>
</template>
