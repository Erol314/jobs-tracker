import type { JobCardData } from '@/components/JobCard.vue';

/** What the chips on a job card mean: a few words each, the job page has the details. */
type Card = Pick<
    JobCardData,
    | 'eligibility'
    | 'fit_score'
    | 'fit'
    | 'remote_policy_type'
    | 'distance_km'
    | 'days_in_stage'
>;

const ELIGIBILITY: Record<string, string> = {
    eligible: 'They can hire you',
    likely: 'They can probably hire you',
    unclear: 'Posting does not say if they can hire you',
    not_eligible: 'They cannot hire you',
};

const REMOTE: Record<string, string> = {
    remote_worldwide: 'Remote from anywhere',
    remote_regions: 'Remote, but only from some regions',
    hybrid: 'Partly in the office',
    onsite: 'In the office',
    unknown: 'Posting does not say if it is remote',
};

export const eligibilityHint = (card: Card) =>
    ELIGIBILITY[card.eligibility ?? ''] ?? '';

export const fitHint = (card: Card) => {
    const missing = card.fit?.missing_must ?? 0;
    return missing
        ? `CV match out of 100, ${missing} must-have${missing === 1 ? '' : 's'} missing`
        : 'CV match out of 100';
};

export const remoteHint = (card: Card) =>
    REMOTE[card.remote_policy_type ?? ''] ?? REMOTE.unknown;

/** The chips in words, a line each: for the keyboard and for screen readers, who meet the card's link first. */
export const cardSummary = (card: Card) =>
    [
        eligibilityHint(card),
        card.fit_score === null
            ? ''
            : `Fit ${card.fit_score}: ${fitHint(card)}`,
        card.remote_policy_type ? remoteHint(card) : '',
    ]
        .filter(Boolean)
        .join('\n');

export const HINTS = {
    distance: 'Office to your home',
    days: 'Days in this column',
    failed: 'Open the job to see why',
    assessing: 'Claude is reading it now',
    assessingPaused: 'Checked once you resume AI',
    checkingAgain: 'Old verdict until the new one is in',
    waiting: 'Open the job to check it now',
    priority: 'One of your priority countries',
    outsideHours: 'Hours outside your timezone window',
    postingClosed: 'No longer on the job board',
    replyReview: 'Claude suggests a new stage',
    replyWaiting: 'Email not read by Claude yet',
    step: 'Where you are in this stage',
};
