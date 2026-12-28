// Step `pr` of the kit: puts a page's screenshots in a new secret gist (outside the repo, so clones don't grow)
// and returns a "Before / after" section for the PR body. Needs `gh`, signed in with the `gist` scope.
import { execFileSync } from 'node:child_process';
import {
    copyFileSync,
    existsSync,
    mkdtempSync,
    rmSync,
    writeFileSync,
} from 'node:fs';
import { tmpdir } from 'node:os';
import { basename, join } from 'node:path';

const run = (cmd, args, cwd) =>
    execFileSync(cmd, args, { cwd, encoding: 'utf8' }).trim();

export function prImages(dir, spec) {
    const tmp = mkdtempSync(join(tmpdir(), 'pr-images-'));
    try {
        const files = ['contact.png'];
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
        for (const f of files) copyFileSync(join(dir, f), join(repo, f));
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
        return prSection(spec, raw, (f) => files.includes(f), url);
    } finally {
        rmSync(tmp, { recursive: true, force: true });
    }
}

// The section itself: the contact sheet, then each screen's description and mark titles (the numbers match the marks
// on the screenshots), then the full-size pairs in a collapsed block.
export function prSection(spec, raw, has, url) {
    const file = (side, shot) => `${side}-${shot.name}.png`;
    const img = (side, shot) =>
        has(file(side, shot))
            ? `![${side}](${raw(file(side, shot))})`
            : '(new)';
    const marks = (side, shot) =>
        (shot[side]?.marks ?? []).map((m) => `${m.n}. ${m.title}`).join(' · ');

    const out = [
        '## Before / after',
        '',
        `![Before and after: all screens](${raw('contact.png')})`,
        '',
    ];
    for (const shot of spec.shots) {
        out.push(
            `**${shot.title ?? shot.name}.**${shot.description ? ` ${shot.description}` : ''}`,
            '',
        );
        for (const side of ['before', 'after']) {
            if (marks(side, shot))
                out.push(
                    `- ${side === 'before' ? 'Before' : 'After'}: ${marks(side, shot)}`,
                );
        }
        if (out.at(-1) !== '') out.push(''); // a screen without marks already ends with one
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
