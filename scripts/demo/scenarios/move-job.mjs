// Moving a job from its own page: an auto-skipped job the owner applied to anyway goes to Applied, and off the
// Auto-skipped list. Runs on the demo database only.
export default async function ({ page, caption, pause, check, php }) {
    const id = php(
        "App\\Models\\JobPosting::whereNotNull('skip_reason')->value('id')",
    );
    await page.goto(`/jobs/${id}`);
    await caption('An auto-skipped job you applied to anyway', 2500);
    await page.locator('[data-test="move-job"]').click();
    await caption('Move to… lists every stage', 1500);
    await page.getByRole('menuitem', { name: 'Applied' }).click();
    await page.getByText('applied', { exact: true }).first().waitFor();
    await pause(1500);

    const job = php(
        `App\\Models\\JobPosting::find(${id})->only(['stage', 'skip_reason'])`,
    );
    check('job moved to applied', job.stage === 'applied', job.stage);
    check(
        'no longer auto-skipped',
        job.skip_reason === null,
        String(job.skip_reason),
    );
}
