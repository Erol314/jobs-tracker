// The keyword fields on the job profile: chips, autocomplete from the CV and Claude's suggestions, too-broad warnings.
export default async function ({
    page,
    caption,
    pause,
    typeSlowly,
    check,
    php,
}) {
    await page.goto('/job-profile');
    const mustHave = page.locator('#must_have_keywords');
    await mustHave.evaluate((el) => el.scrollIntoView({ block: 'center' }));
    await caption(
        'Must-have keywords are chips, with Claude’s suggestions from the CV underneath',
        2500,
    );

    await caption('Typing “li” offers Livewire: matched on word starts', 600);
    await mustHave.click();
    await typeSlowly('li');
    await pause(1800);
    await caption('Enter adds the best match', 600);
    await page.keyboard.press('Enter');
    await pause(1200);

    await caption(
        '“v”: Vue is a core CV skill, but too broad as a must-have (any one keyword lets a job in)',
        600,
    );
    await typeSlowly('v');
    await pause(2800);
    await page.keyboard.press('Backspace'); // deleting reopens the list: close it after
    await page.keyboard.press('Escape');

    await caption('One click adds one of Claude’s picks', 800);
    await page
        .getByRole('button', { name: 'Symfony', exact: true })
        .first()
        .click(); // the pick under the field
    await pause(1200);

    const mustNot = page.locator('#must_not_keywords');
    await mustNot.evaluate((el) => el.scrollIntoView({ block: 'center' }));
    await caption(
        'Must-not keywords: Claude suggests what your CV does not cover',
        600,
    );
    await mustNot.click();
    await pause(1500);
    await page.getByRole('option', { name: /Drupal/ }).click();
    await pause(1000);

    await caption('Save', 400);
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await page.getByText('Job profile saved.').waitFor();
    await pause(1500);

    const saved = php(
        'App\\Models\\Profile::current()->only(["must_have_keywords", "must_not_keywords"])',
    );
    check(
        'must-have saved with Livewire and Symfony',
        ['php', 'laravel', 'Livewire', 'Symfony'].every((k) =>
            saved.must_have_keywords.includes(k),
        ),
        saved.must_have_keywords.join(', '),
    );
    check('Vue not added', !saved.must_have_keywords.includes('Vue'));
    check(
        'must-not saved with Drupal',
        saved.must_not_keywords.includes('Drupal'),
        saved.must_not_keywords.join(', '),
    );
    await caption(
        'Saved: php, laravel, Livewire, Symfony · must-not: wordpress, Drupal',
        2500,
    );
}
