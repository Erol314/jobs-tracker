// The browser, loaded only by the steps that need one: prune and clean run without Playwright.
import { existsSync, readdirSync } from 'node:fs';
import { homedir } from 'node:os';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';

let chromium;

/** Playwright's own browser, or the newest Chromium installed for another Playwright version. */
export async function launch(root) {
    if (!chromium) {
        const playwright = await import(
            pathToFileURL(join(root, 'node_modules/playwright/index.mjs')).href
        );
        // This app marks elements with data-test="…": page.getByTestId('verdict') finds them.
        playwright.selectors.setTestIdAttribute('data-test');
        chromium = playwright.chromium;
    }
    try {
        return await chromium.launch();
    } catch (error) {
        const cache = join(homedir(), '.cache/ms-playwright');
        const dir = existsSync(cache)
            ? readdirSync(cache)
                  .filter((d) => /^chromium-\d+$/.test(d))
                  .sort((x, y) => Number(x.slice(9)) - Number(y.slice(9)))
                  .pop()
            : null;
        if (!dir) throw error;
        return chromium.launch({
            executablePath: join(cache, dir, 'chrome-linux64/chrome'),
            args: ['--headless=new'],
        });
    }
}
