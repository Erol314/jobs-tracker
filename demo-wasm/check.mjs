// Checks the built demo (demo-wasm/build.sh) in a real browser: serves demo-wasm/public, waits for the app to sign the
// visitor in, opens every page of scripts/widths/pages.json, moves a job, re-checks it (DemoGateway answers), uploads
// a .docx CV, reloads the tab and looks whether the move and the file were kept, then opens a second tab, which must
// wait. Prints times; exits 1 on any problem. Screens: .out/shots/.
// node demo-wasm/check.mjs
import { execFileSync, spawn } from 'node:child_process';
import { mkdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { DatabaseSync } from 'node:sqlite';
import { launch } from '../scripts/ui-changes/lib/browser.mjs';

const root = join(import.meta.dirname, '..');
const shots = join(import.meta.dirname, '.out/shots');
mkdirSync(shots, { recursive: true });
const port = 8790;
const server = spawn(
    'python3',
    [
        '-m',
        'http.server',
        String(port),
        '-d',
        join(import.meta.dirname, 'public'),
    ],
    { stdio: 'ignore' },
);
await new Promise((r) => setTimeout(r, 800));
const base = `http://localhost:${port}/`;
const db = new DatabaseSync(join(root, 'database/demo.sqlite'), {
    readOnly: true,
});
const one = (sql) => String(Object.values(db.prepare(sql).get())[0]);
const ids = {
    job: one('select min(id) from job_postings'),
    cv: one('select min(id) from cv_versions'),
};
const pages = JSON.parse(
    readFileSync(join(root, 'scripts/widths/pages.json'), 'utf8'),
).pages.filter((p) => !p.guest);

const browser = await launch(root);
const context = await browser.newContext({
    viewport: { width: 1280, height: 860 },
});
const page = await context.newPage();
const logs = [];
page.on('console', (m) => m.type() === 'error' && logs.push(m.text()));
page.on('pageerror', (e) => logs.push(String(e)));
page.on(
    'response',
    (r) => r.status() >= 400 && logs.push(`${r.status()} ${r.url()}`),
);
const lines = [];
const problems = [];
const check = (ok, what) => {
    lines.push(`${ok ? 'ok  ' : 'FAIL'} ${what}`);
    if (!ok) problems.push(what);
};
const frameOf = async () =>
    (await page.waitForSelector('#frame')).contentFrame();
const t0 = Date.now();
try {
    await page.goto(base);
    let frame = await frameOf();
    await frame.waitForURL(/\/app\/.+/, { timeout: 180_000 });
    await frame.waitForLoadState('load');
    const first = new URL(frame.url()).pathname;
    check(
        first.endsWith('/board'),
        `first page ${first} after ${Date.now() - t0} ms (signed in by itself)`,
    );
    check(
        await frame.getByTestId('demo-banner').isVisible(),
        'demo banner shown',
    );
    await page.screenshot({ path: join(shots, '00-first.png') });

    for (const [i, p] of pages.entries()) {
        const url = p.url.replace('{job}', ids.job).replace('{cv}', ids.cv);
        const t = Date.now();
        let status = '?';
        try {
            status =
                (
                    await frame.goto(`${base}app${url}`, { timeout: 60_000 })
                )?.status() ?? 'no response';
            await frame
                .waitForLoadState('networkidle', { timeout: 15_000 })
                .catch(() => {});
        } catch (e) {
            status = `failed: ${String(e).split('\n')[0]}`;
        }
        const text = await frame
            .locator('body')
            .innerText()
            .catch(() => '');
        const error = /Whoops|Server Error|Exception/.test(text)
            ? `: ${text.slice(0, 200).replaceAll('\n', ' ')}`
            : '';
        check(
            status === 200 && !error,
            `${status} ${Date.now() - t} ms ${url}${error}`,
        );
        await page.screenshot({
            path: join(
                shots,
                `${String(i + 1).padStart(2, '0')}${url.replaceAll('/', '_')}.png`,
            ),
        });
    }

    const jobUrl = `${base}app/jobs/${ids.job}`;
    await frame.goto(jobUrl);
    let t = Date.now();
    await frame.getByTestId('move-job').click();
    await frame.getByRole('menuitem', { name: 'Interviewing' }).click();
    await frame.waitForLoadState('networkidle').catch(() => {});
    lines.push(`     move to Interviewing: ${Date.now() - t} ms`);
    t = Date.now();
    // A new row in the job's Checks list and DemoGateway's note: the showcase's older answer has the note too
    const rows = frame
        .locator('section', {
            has: frame.getByRole('heading', { name: 'Checks', exact: true }),
        })
        .locator('li');
    const before = await rows.count();
    await frame.getByRole('button', { name: 'Re-check with Opus' }).click();
    const answered = await rows
        .nth(before)
        .waitFor({ timeout: 60_000 })
        .then(
            async () =>
                (await frame
                    .getByText('made up by simple rules', { exact: false })
                    .count()) > 0,
            () => false,
        );
    check(
        answered,
        `re-check answered by DemoGateway after ${Date.now() - t} ms`,
    );
    await page.screenshot({ path: join(shots, '90-after-recheck.png') });

    // A .docx CV: its text is read through the zip extension, the file kept in IndexedDB (storage/app/private)
    const docx = join(shots, '../Demo CV.docx');
    const xml =
        '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>' +
        '<w:p><w:r><w:t>Uploaded in the demo check</w:t></w:r></w:p></w:body></w:document>';
    execFileSync('python3', [
        '-c',
        'import sys, zipfile\nwith zipfile.ZipFile(sys.argv[1], "w") as z: z.writestr("word/document.xml", sys.argv[2])',
        docx,
        xml,
    ]);
    await frame.goto(`${base}app/cv`);
    await frame.getByRole('button', { name: 'New version' }).click();
    await frame.locator('#cv-file').setInputFiles(docx);
    await frame.getByRole('button', { name: 'Save version' }).click();
    await frame.waitForURL(/\/cv\/\d+$/, { timeout: 60_000 }).catch(() => {});
    const cvUrl = frame.url();
    await frame.getByRole('button', { name: 'Text Claude reads' }).click();
    const read = await frame
        .getByText('Uploaded in the demo check')
        .first()
        .waitFor({ timeout: 15_000 })
        .then(
            () => true,
            () => false,
        );
    await page.screenshot({ path: join(shots, '92-cv-uploaded.png') });
    check(
        /\/cv\/\d+$/.test(cvUrl) && read,
        `a .docx CV uploaded and its text read (${cvUrl})`,
    );

    t = Date.now();
    await page.reload();
    frame = await frameOf();
    await frame.waitForURL(/\/app\/.+/, { timeout: 180_000 });
    lines.push(
        `     tab reload -> ${new URL(frame.url()).pathname} after ${Date.now() - t} ms`,
    );
    await frame.goto(jobUrl);
    const kept = await frame
        .getByText('Interviewing', { exact: true })
        .first()
        .isVisible()
        .catch(() => false);
    check(kept, 'after the reload the job is still in Interviewing');
    const file = await frame.evaluate(
        async (url) => (await fetch(url)).status,
        `${cvUrl}/file`,
    );
    check(
        file === 200,
        `after the reload the CV file is still there (${file})`,
    );
    await page.screenshot({ path: join(shots, '91-after-reload.png') });

    // A second tab would keep its own copy of the data and overwrite this one's: it waits instead
    const other = await context.newPage();
    await other.goto(base);
    check(
        await other
            .getByText('open in another tab')
            .waitFor({ timeout: 30_000 })
            .then(
                () => true,
                () => false,
            ),
        'a second tab says the demo is open in another tab',
    );
    await other.close();
} catch (e) {
    problems.push(String(e).split('\n')[0]);
    await page
        .screenshot({ path: join(shots, '99-failed.png') })
        .catch(() => {});
} finally {
    console.log(lines.join('\n'));
    if (logs.length)
        console.log(
            `\nconsole errors:\n${[...new Set(logs)].slice(0, 20).join('\n')}`,
        );
    console.log(
        problems.length
            ? `\n${problems.length} problem(s):\n${problems.join('\n')}`
            : '\nAll good.',
    );
    await browser.close();
    server.kill();
}
process.exitCode = problems.length ? 1 : 0;
