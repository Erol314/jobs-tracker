// The board's stages, the steps inside them and the reasons a job closes: one place for names and hints.
// Values match App\Enums\Stage, Step and ClosedReason.

export type StageInfo = { key: string; title: string; hint: string };

export const STAGES: StageInfo[] = [
    {
        key: 'inbox',
        title: 'Inbox',
        hint: 'New jobs, already checked and scored. Decide: worth applying, or close it.',
    },
    {
        key: 'to_apply',
        title: 'To apply',
        hint: 'You want this one. Tailor your CV and cover letter, then send the application.',
    },
    {
        key: 'applied',
        title: 'Applied',
        hint: 'Application sent, waiting for a person to answer. Step: acknowledged, once a "we got it" mail came.',
    },
    {
        key: 'interviewing',
        title: 'Interviewing',
        hint: 'A person answered: calls, test tasks, interviews. Pick the round on the card.',
    },
    {
        key: 'offer',
        title: 'Offer',
        hint: 'An offer is on the table. Close it as hired or offer declined once you decide.',
    },
    {
        key: 'closed',
        title: 'Closed',
        hint:
            'Finished: hired, offer declined, rejected, ghosted, withdrawn, posting closed, not eligible, ' +
            'not interested.',
    },
];

export const STEPS: Record<string, { key: string; title: string }[]> = {
    applied: [{ key: 'acknowledged', title: 'Acknowledged' }],
    interviewing: [
        { key: 'screening', title: 'Screening call' },
        { key: 'test_task', title: 'Test task' },
        { key: 'technical', title: 'Technical interview' },
        { key: 'final', title: 'Final interview' },
        { key: 'references', title: 'References' },
    ],
    offer: [
        { key: 'received', title: 'Received' },
        { key: 'negotiating', title: 'Negotiating' },
    ],
};

const words = (s: string) => s.replaceAll('_', ' ');

export const stageLabel = (s: string | null | undefined) =>
    s ? (STAGES.find((x) => x.key === s)?.title ?? words(s)) : '';

export const stepLabel = (s: string | null | undefined) =>
    s
        ? (Object.values(STEPS)
              .flat()
              .find((x) => x.key === s)?.title ?? words(s))
        : '';

export const reasonLabel = (s: string | null | undefined) =>
    s ? words(s) : '';

/** Badge colours for Claude's verdict on a job, on its card and its page. */
export const eligibilityClass: Record<string, string> = {
    eligible:
        'border-verdict-eligible-border bg-verdict-eligible text-verdict-eligible-foreground',
    likely: 'border-verdict-likely-border bg-verdict-likely text-verdict-likely-foreground',
    unclear:
        'border-verdict-unclear-border bg-verdict-unclear text-verdict-unclear-foreground',
    not_eligible:
        'border-verdict-not-eligible-border bg-verdict-not-eligible text-verdict-not-eligible-foreground',
};

/** Badge colours for a closed job: a good end in green, a bad one muted. */
export const reasonClass: Record<string, string> = {
    hired: 'bg-success text-success-foreground',
    offer_declined: 'bg-info text-info-foreground',
};
