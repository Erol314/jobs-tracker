// The model fields in Claude settings: a grouped list instead of a text field, a typed id for anything else,
// and, with an API key, Anthropic's live list with a warning for a model headed for retirement.
export default async function ({
    page,
    caption,
    pause,
    typeSlowly,
    check,
    php,
}) {
    await page.goto('/settings/claude');
    const first = page.locator('#default_model');
    await first.evaluate((el) => el.scrollIntoView({ block: 'center' }));
    await caption(
        'Without an API key: the built-in list, grouped by line, with prices',
        600,
    );
    await first.click();
    await pause(2500);
    await page.getByRole('option', { name: /Claude Sonnet 5\.5/ }).click();
    await pause(800);

    await caption('Any other model: “Other model ID…” opens a text field', 600);
    await page.locator('#recheck_model').click();
    await pause(800);
    await page.getByRole('option', { name: 'Other model ID…' }).click();
    await page.getByPlaceholder('claude-…').fill('');
    await typeSlowly('claude-fable-5-2');
    await pause(1000);

    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await page.getByText('Claude settings saved.').waitFor();
    await pause(800);
    const saved = php(
        'App\\Models\\AppSetting::current()->only(["default_model", "recheck_model"])',
    );
    check(
        'both models saved',
        saved.default_model === 'claude-sonnet-5-5' &&
            saved.recheck_model === 'claude-fable-5-2',
        JSON.stringify(saved),
    );

    // A saved key with Anthropic's answer already cached: the page reads the cache and makes no request.
    php(`(function () {
        App\\Models\\AppSetting::current()->update(['claude_api_key' => 'sk-ant-demo', 'default_model' => 'claude-haiku-4-5']);
        $m = fn ($id, $name, $line, $created, $extra = []) => [...['id' => $id, 'name' => $name, 'line' => $line, 'deprecated' => false, 'retires_at' => null, 'created_at' => $created], ...$extra];
        Illuminate\\Support\\Facades\\Cache::put('claude-models', [
            $m('claude-haiku-5-5', 'Claude Haiku 5.5', 'haiku', '2026-09-01T00:00:00+00:00'),
            $m('claude-haiku-4-5', 'Claude Haiku 4.5', 'haiku', '2025-10-01T00:00:00+00:00', ['deprecated' => true, 'retires_at' => '2027-02-15']),
            $m('claude-sonnet-5-5', 'Claude Sonnet 5.5', 'sonnet', '2026-10-01T00:00:00+00:00'),
            $m('claude-opus-5-5', 'Claude Opus 5.5', 'opus', '2026-10-01T00:00:00+00:00'),
            $m('claude-opus-6', 'Claude Opus 6', 'opus', '2027-01-01T00:00:00+00:00'),
            $m('claude-fable-5-2', 'Claude Fable 5.2', 'fable', '2026-11-01T00:00:00+00:00'),
        ], 3600);
        return true;
    })()`);
    await page.reload();
    await first.evaluate((el) => el.scrollIntoView({ block: 'center' }));
    await caption(
        'With a key: Anthropic’s live list; a new model shows up by itself',
        600,
    );
    await page.locator('#recheck_model').click();
    await pause(2500);
    await page.keyboard.press('Escape');

    await caption(
        'A model headed for retirement gets a warning and a one-click switch',
        2500,
    );
    await page
        .getByRole('button', { name: /Switch to Claude Haiku 5\.5/ })
        .click();
    await pause(1500);
    check(
        'switch picks the newest of the same line',
        (await first.textContent()).includes('Claude Haiku 5.5'),
    );
}
