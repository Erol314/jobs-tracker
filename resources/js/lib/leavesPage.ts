// Whether an Inertia visit replaces the page, dropping unsaved form state.
// Posts, polls and reloads keep state (preserveState), so they don't.
export const leavesPage = (visit: {
    method: string;
    preserveState?: unknown;
}): boolean => visit.method === 'get' && !visit.preserveState;
