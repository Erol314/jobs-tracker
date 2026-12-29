// Step `pr` of the kit: puts a page's screenshots in a new secret gist (outside the repo, so clones don't grow)
// and returns a "Before / after" section for the PR body. Needs `gh`, signed in with the `gist` scope.
// The section shows each screen cropped to the area its marks cover: a PR is read at about 900 px wide, where a whole
// screen, or the contact sheet, is too small to read. The crops go to the gist only; the page's folder is not changed.
import { execFileSync } from 'node:child_process';
import {
    copyFileSync,
    existsSync,
    mkdtempSync,
    readFileSync,
    rmSync,
    writeFileSync,
} from 'node:fs';
import { tmpdir } from 'node:os';
import { basename, join } from 'node:path';
import { launch } from './browser.mjs';
import { load } from './report.mjs';

const run = (cmd, args, cwd) =>
    execFileSync(cmd, args, { cwd, encoding: 'utf8' }).trim();

/** The area of one screen to show in the PR: every mark of both sides with room around it, at least `min` in size,
 * inside the image. Both sides get the same area, so they line up. null when the screen has no marks. */
export function cropBox(
    boxes,
    image,
    { pad = 40, min = { width: 640, height: 200 } } = {},
) {
    if (!boxes.length) return null;
    const x1 = Math.min(...boxes.map((b) => b.x)) - pad;
    const y1 = Math.min(...boxes.map((b) => b.y)) - pad;
    const x2 = Math.max(...boxes.map((b) => b.x + b.width)) + pad;
    const y2 = Math.max(...boxes.map((b) => b.y + b.height)) + pad;
    // Grow to the minimum around the middle, then slide back inside the image.
    const axis = (lo, hi, least, size) => {
        const grow = Math.max(least - (hi - lo), 0) / 2;
        let a = Math.round(lo - grow);
        let b = Math.round(hi + grow);
        if (a < 0) [a, b] = [0, b - a];
        if (b > size) [a, b] = [Math.max(a - (b - size), 0), size];
        return [a, b - a];
    };
    const [x, width] = axis(x1, x2, min.width, image.width);
    const [y, height] = axis(y1, y2, min.height, image.height);
    return { x, y, width, height };
}

// A PNG's size, from its IHDR header.
const pngSize = (file) => {
    const b = readFileSync(file);
    return { width: b.readUInt32BE(16), height: b.readUInt32BE(20) };
};

/** <side>-<shot>-crop.png in `out` for each screen with marks; returns the file names. */
export async function crops(f, out) {
    const marks = {};
    for (const side of ['before', 'after']) {
        for (const r of load(f, side)?.results ?? []) {
            marks[r.shot] = [
                ...(marks[r.shot] ?? []),
                ...(r.marks ?? []).map((m) => m.box).filter(Boolean),
            ];
        }
    }
    const jobs = [];
    for (const shot of f.spec.shots) {
        for (const side of ['before', 'after']) {
            const src = join(f.dir, `${side}-${shot.name}.png`);
            const box =
                existsSync(src) &&
                cropBox(marks[shot.name] ?? [], pngSize(src));
            if (box)
                jobs.push({ src, box, name: `${side}-${shot.name}-crop.png` });
        }
    }
    if (!jobs.length) return [];
    const browser = await launch(f.root);
    try {
        for (const { src, box, name } of jobs) {
            const page = await browser.newPage({
                viewport: { width: box.width, height: box.height },
            });
            const data = readFileSync(src).toString('base64');
            await page.setContent(
                `<body style="margin:0"><img style="position:absolute;left:${-box.x}px;top:${-box.y}px" ` +
                    `src="data:image/png;base64,${data}"></body>`,
            );
            await page.screenshot({ path: join(out, name) });
            await page.close();
        }
    } finally {
        await browser.close();
    }
    return jobs.map((j) => j.name);
}

export async function prImages(f) {
    const { dir, spec } = f;
    const tmp = mkdtempSync(join(tmpdir(), 'pr-images-'));
    try {
        const files = [];
        for (const shot of spec.shots) {
            for (const side of ['before', 'after']) {
                if (existsSync(join(dir, `${side}-${shot.name}.png`)))
                    files.push(`${side}-${shot.name}.png`);
            }
        }

        // A gist starts with a text file; the PNGs go in with a push to its git repo.
        writeFileSync(
            join(tmp, 'README.md'),
            `Before/after screenshots (demo data): ${spec.title ?? basename(dir)}\n`,
        );
        const url = run(
            'gh',
            [
                'gist',
                'create',
                '--desc',
                `UI before/after: ${spec.title ?? basename(dir)}`,
                'README.md',
            ],
            tmp,
        );
        const id = basename(url);
        // HTTPS with gh's token, so it works without an SSH key for gist.github.com.
        const git = [
            '-c',
            'credential.helper=',
            '-c',
            'credential.helper=!gh auth git-credential',
        ];
        run(
            'git',
            [
                ...git,
                'clone',
                '-q',
                `https://gist.github.com/${id}.git`,
                'gist',
            ],
            tmp,
        );
        const repo = join(tmp, 'gist');
        for (const file of files)
            copyFileSync(join(dir, file), join(repo, file));
        files.push(...(await crops(f, repo)));
        run('git', ['add', '.'], repo);
        // Committed as the GitHub login with its noreply address: no personal email in the gist.
        const [user, uid] = run('gh', [
            'api',
            'user',
            '-q',
            '.login + " " + (.id|tostring)',
        ]).split(' ');
        const who = [
            '-c',
            `user.name=${user}`,
            '-c',
            `user.email=${uid}+${user}@users.noreply.github.com`,
        ];
        run('git', [...who, 'commit', '-q', '-m', 'Screenshots'], repo);
        run('git', [...git, 'push', '-q'], repo);

        const sha = run('git', ['rev-parse', 'HEAD'], repo);
        const raw = (f) =>
            `https://gist.githubusercontent.com/${user}/${id}/raw/${sha}/${f}`;
        return prSection(spec, raw, (file) => files.includes(file), url);
    } finally {
        rmSync(tmp, { recursive: true, force: true });
    }
}

// The section itself: each screen's description, then per side its mark titles (numbered as on the screenshots) over
// the cropped screen, then the full-size pairs in a collapsed block.
export function prSection(spec, raw, has, url) {
    const file = (side, shot) => `${side}-${shot.name}.png`;
    const img = (side, shot) =>
        has(file(side, shot))
            ? `![${side}](${raw(file(side, shot))})`
            : '(new)';
    const marks = (side, shot) =>
        (shot[side]?.marks ?? []).map((m) => `${m.n}. ${m.title}`).join(' · ');

    const out = ['## Before / after', ''];
    for (const shot of spec.shots) {
        out.push(
            `**${shot.title ?? shot.name}.**${shot.description ? ` ${shot.description}` : ''}`,
            '',
        );
        for (const side of ['before', 'after']) {
            const label = side === 'before' ? 'Before' : 'After';
            const crop = `${side}-${shot.name}-crop.png`;
            if (has(crop)) {
                out.push(
                    `${label}${marks(side, shot) ? `: ${marks(side, shot)}` : ''}`,
                    '',
                    `![${side}, cropped](${raw(crop)})`,
                    '',
                );
            } else if (marks(side, shot)) {
                out.push(`${label}: ${marks(side, shot)}`, '');
            }
        }
    }
    out.push('<details><summary>Full-size screenshots</summary>', '');
    for (const shot of spec.shots) {
        out.push(
            `### ${shot.title ?? shot.name}`,
            '',
            '| Before | After |',
            '| --- | --- |',
        );
        out.push(`| ${img('before', shot)} | ${img('after', shot)} |`, '');
    }
    out.push('</details>', '', `<sub>Demo data only. Images: ${url}</sub>`);
    return out.join('\n');
}
