// A reply the hourly check found but Claude has not read yet: visible on the board, the job page and Replies.
// Runs on seeded replies only: the demo never talks to Google, and "Sort now" is not pressed (it would start Claude Code).
export default async function ({ page, caption, pause, check }) {
    await page.goto('/board');
    await caption('The board marks jobs with a reply', 2500);
    const badge = page.locator('[data-test="reply-badge"]').first();
    check(
        'board card shows a reply badge',
        await badge.isVisible(),
        await badge.textContent(),
    );

    await page
        .getByRole('link', { name: /Senior PHP Engineer/ })
        .first()
        .click();
    const onJob = page.locator('[data-test="waiting-replies"]');
    await onJob.waitFor();
    await onJob.evaluate((el) => el.scrollIntoView({ block: 'center' }));
    await caption(
        'On the job: the email found, before Claude has read it',
        3500,
    );
    check(
        'job page lists the waiting reply',
        (await onJob.textContent()).includes('Ana Petrović'),
    );

    await page.goto('/replies');
    const onReplies = page.locator('[data-test="waiting-replies"]');
    await onReplies.waitFor();
    await caption(
        'Replies: what is waiting, with Sort now and the command',
        3500,
    );
    check(
        'replies page lists the waiting reply with its likely job',
        (await onReplies.textContent()).includes(
            'probably Senior PHP Engineer',
        ),
    );
    await pause(500);
}
