import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { NO_ANSWER } from '@/lib/api';

export function initializeFlashToast(): void {
    router.on('flash', (event) => {
        const data = event.detail.flash.toast;

        if (!data) {
            return;
        }

        toast[data.type](data.message);
    });
    // Without this a press would simply do nothing. One message is enough, however often it is tried.
    router.on('networkError', () => {
        toast.error(NO_ANSWER, { id: 'no-answer' });
    });
}
