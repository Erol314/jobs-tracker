import { defaultDocument, useEventListener } from '@vueuse/core';
import { ref } from 'vue';

/** True once the word is typed anywhere outside a text field. */
export function useSecretWord(word: string) {
    const found = ref(false);
    let typed = '';

    useEventListener(defaultDocument, 'keydown', (event: KeyboardEvent) => {
        const el = event.target as HTMLElement | null;
        if (
            event.ctrlKey ||
            event.metaKey ||
            event.altKey ||
            event.key.length !== 1 ||
            el?.isContentEditable ||
            el?.closest?.('input, textarea, select')
        )
            return;
        typed = (typed + event.key.toLowerCase()).slice(-word.length);
        if (typed === word) {
            typed = '';
            found.value = true;
        }
    });

    return { found };
}
