/** Why a job was auto-skipped, as the chips and rows of the skipped view name it. Keys are SkipReason values. */
export const SKIP_REASONS: Record<string, { title: string; profile: boolean }> =
    {
        not_eligible: { title: 'Not eligible', profile: false },
        keyword: { title: 'Keyword', profile: true },
        keyword_only_in_description: {
            title: 'Keyword only in description',
            profile: true,
        },
        location: { title: 'Location', profile: true },
        work_mode: { title: 'Work mode', profile: true },
        distance: { title: 'Distance', profile: true },
        timezone: { title: 'Timezone', profile: true },
        hiring_route: { title: 'Hiring route', profile: true },
        seniority: { title: 'Seniority', profile: true },
        language: { title: 'Language', profile: true },
        salary: { title: 'Salary', profile: true },
        employment_type: { title: 'Employment type', profile: true },
        company_fact: { title: 'Company cannot hire you', profile: false },
        blocked_company: { title: 'Blocked company', profile: false },
    };

export const skipTitle = (reason: string | null) =>
    reason
        ? (SKIP_REASONS[reason]?.title ?? reason.replaceAll('_', ' '))
        : 'Other';

/** One chip per reason that has jobs, the biggest group first; ties keep the order the jobs came in. */
export const skipGroups = (cards: { skip_reason: string | null }[]) => {
    const counts = new Map<string, number>();

    for (const c of cards) {
        const r = c.skip_reason ?? '';
        counts.set(r, (counts.get(r) ?? 0) + 1);
    }

    return [...counts]
        .map(([reason, count]) => ({ reason, count }))
        .sort((a, b) => b.count - a.count);
};
