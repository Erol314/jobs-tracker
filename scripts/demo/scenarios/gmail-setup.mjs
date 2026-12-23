// The Gmail setup wizard on Settings → Email, from no mailbox to "Connect Gmail". Made-up project and client values;
// the demo never goes to Google.
export default async function ({
    page,
    caption,
    pause,
    typeSlowly,
    check,
    php,
}) {
    php(
        'App\\Models\\MailAccount::query()->delete() + App\\Models\\AppSetting::current()->update(["google_project_id" => null, "google_client_id" => null, "google_client_secret" => null])',
    );
    await page.goto('/settings/email');
    const title = page.locator('[data-test="wizard-step-title"]');
    const next = page.getByRole('button', { name: 'Done, next step' });

    await caption(
        'No mailbox yet: the wizard takes you through Google’s setup, one step at a time',
        3000,
    );

    await caption(
        'Step 1: create a project, then paste its ID. A project name is caught',
        800,
    );
    await page.locator('#google_project_id').click();
    await typeSlowly('Jobs tracker');
    await page.getByRole('button', { name: 'Save and continue' }).click();
    await page.getByText('That does not look like a project ID').waitFor();
    await pause(2200);
    await page.locator('#google_project_id').fill('');
    await typeSlowly('jobs-tracker-481302');
    await page.getByRole('button', { name: 'Save and continue' }).click();
    await title.filter({ hasText: 'Turn on the Gmail API' }).waitFor();

    await caption('Every link opens the right page of your own project', 2800);
    await next.click();
    await caption(
        'Step 3: what to fill in on each part of Google’s form',
        3500,
    );
    await next.click();
    await caption(
        'Step 4: allow read-only Gmail, with the value to copy',
        3000,
    );
    await next.click();
    await caption(
        'Step 5: add yourself as a test user, so Google lets you sign in',
        3000,
    );
    await next.click();

    await caption('Step 6: create the client and paste its ID and secret', 800);
    await page.locator('#google_client_id').click();
    await typeSlowly('481302718263-demo1example.apps.googleusercontent.com');
    await page.locator('#google_client_secret').click();
    await typeSlowly('GOCSPX-demo-not-a-secret');
    await page.getByRole('button', { name: 'Save and continue' }).click();
    await title.filter({ hasText: 'Connect Gmail' }).waitFor();
    await caption('Step 7: what Google will ask, then Connect Gmail', 3500);

    const s = php(
        '["project" => App\\Models\\AppSetting::current()->google_project_id, "client" => App\\Models\\AppSetting::current()->google_client_id, "has_secret" => filled(App\\Models\\AppSetting::current()->google_client_secret), "accounts" => App\\Models\\MailAccount::count()]',
    );
    check('project ID saved', s.project === 'jobs-tracker-481302', s.project);
    check(
        'client ID saved',
        s.client === '481302718263-demo1example.apps.googleusercontent.com',
        s.client,
    );
    check('client secret saved', s.has_secret === true);
    check(
        'not connected until Google says so',
        s.accounts === 0,
        String(s.accounts),
    );
    check(
        'Connect Gmail button shown',
        await page.getByRole('link', { name: 'Connect Gmail' }).isVisible(),
    );
}
