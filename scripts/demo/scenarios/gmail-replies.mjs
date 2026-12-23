// Replies from Gmail: the connected account, a reply sorted by Claude, accepting its stage suggestion.
// Runs on seeded replies only: the demo never talks to Google.
export default async function ({ page, caption, pause, check, php }) {
    await page.goto('/settings/email');
    await caption(
        'Settings → Email: Gmail connected read-only, checked every hour',
        3000,
    );

    await page.goto('/replies');
    await caption(
        'Replies: Claude matched an email to an application and sorted it',
        3000,
    );
    await caption(
        'It suggests a stage change; nothing moves until you accept',
        2500,
    );
    await page.getByRole('button', { name: 'Accept' }).click();
    await page.getByText('Moved to in process.').waitFor();
    await pause(1500);

    await caption(
        'The newsletter matched no application, so it is set aside',
        1200,
    );
    await page
        .getByText('Not matched to a job')
        .evaluate((el) => el.scrollIntoView({ block: 'center' }));
    await pause(2000);

    await caption('On the job: the email is on the timeline', 800);
    await page
        .getByRole('link', { name: 'Senior PHP Engineer at Tailspin Travel' })
        .first()
        .click();
    await page.getByText('Timeline').waitFor();
    await page
        .getByText('Timeline')
        .evaluate((el) => el.scrollIntoView({ block: 'start' }));
    await pause(3000);

    const job = php(
        'App\\Models\\JobPosting::whereHas("company", fn ($q) => $q->where("name", "Tailspin Travel"))->sole()->only(["id", "stage"])',
    );
    const reply = php(
        'App\\Models\\MailMessage::where("provider_message_id", "demo0000000001")->sole()->only(["suggestion_handled_at"])',
    );
    const stageEvents = php(
        `App\\Models\\JobEvent::where("job_posting_id", ${job.id})->where("type", "stage_changed")->count()`,
    );
    const emailEvents = php(
        `App\\Models\\JobEvent::where("job_posting_id", ${job.id})->where("type", "email")->count()`,
    );
    check('job moved to in process', job.stage === 'in_process', job.stage);
    check(
        'suggestion marked handled',
        reply.suggestion_handled_at !== null,
        String(reply.suggestion_handled_at),
    );
    check('exactly one stage change', stageEvents === 1, String(stageEvents));
    check(
        'the email is on the timeline',
        emailEvents === 1,
        String(emailEvents),
    );
    await caption(
        'Moved to In process, with the email on the job’s timeline',
        2500,
    );
}
