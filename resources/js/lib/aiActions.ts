/** What a call to Claude was for (App\Enums\AiAction), in the fixed order the chart colours them. */
export const AI_ACTIONS = [
    { key: 'check', label: 'Job checks', color: 'bg-series-1' },
    { key: 'recheck', label: 'Re-checks', color: 'bg-series-2' },
    { key: 'reply', label: 'Replies', color: 'bg-series-3' },
    { key: 'cover_letter', label: 'Cover letters', color: 'bg-series-4' },
    { key: 'cv_read', label: 'CV reading', color: 'bg-series-5' },
    { key: 'keywords', label: 'Keywords', color: 'bg-series-6' },
] as const;

export type AiActionKey = (typeof AI_ACTIONS)[number]['key'];

export function actionOf(key: string) {
    return (
        AI_ACTIONS.find((a) => a.key === key) ?? {
            key,
            label: key,
            color: 'bg-muted-foreground',
        }
    );
}

/** Every date from `from` to `to` (YYYY-MM-DD, both included), for a chart that shows days without spend too. */
export function daysBetween(from: string, to: string): string[] {
    const days: string[] = [];
    const day = new Date(`${from}T00:00:00Z`);
    const end = new Date(`${to}T00:00:00Z`);
    while (day <= end) {
        days.push(day.toISOString().slice(0, 10));
        day.setUTCDate(day.getUTCDate() + 1);
    }

    return days;
}

const compact = new Intl.NumberFormat('en-US', {
    notation: 'compact',
    maximumFractionDigits: 1,
});

/** 1234567 → "1.2M" */
export const tokens = (n: number) => compact.format(n);
