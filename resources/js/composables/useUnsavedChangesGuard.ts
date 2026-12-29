import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted } from 'vue';
import { leavesPage } from '@/lib/leavesPage';

const message = 'You have unsaved changes. Leave this page and lose them?';

// Asks before a visit or a tab close drops unsaved form edits. Listens only once mounted: setup also runs
// during server-side rendering, where there is no window.
export function useUnsavedChangesGuard(isDirty: () => boolean) {
    let stopRouter = () => {};

    const onUnload = (event: BeforeUnloadEvent) => {
        if (isDirty()) {
            event.preventDefault();
        }
    };

    onMounted(() => {
        stopRouter = router.on('before', (event) => {
            if (!leavesPage(event.detail.visit) || !isDirty()) {
                return;
            }
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
        window.addEventListener('beforeunload', onUnload);
    });

    onBeforeUnmount(() => {
        stopRouter();
        window.removeEventListener('beforeunload', onUnload);
    });
}
