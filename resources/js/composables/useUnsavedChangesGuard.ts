import { router } from '@inertiajs/vue3';
import { onBeforeUnmount } from 'vue';
import { leavesPage } from '@/lib/leavesPage';

const message = 'You have unsaved changes. Leave this page and lose them?';

// Asks before a visit or a tab close drops unsaved form edits.
export function useUnsavedChangesGuard(isDirty: () => boolean) {
    const stopRouter = router.on('before', (event) => {
        if (!leavesPage(event.detail.visit) || !isDirty()) {
            return;
        }
        if (!window.confirm(message)) {
            event.preventDefault();
        }
    });

    const onUnload = (event: BeforeUnloadEvent) => {
        if (isDirty()) {
            event.preventDefault();
        }
    };
    window.addEventListener('beforeunload', onUnload);

    onBeforeUnmount(() => {
        stopRouter();
        window.removeEventListener('beforeunload', onUnload);
    });
}
