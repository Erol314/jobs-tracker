// The two code trees a page compares: "before" (a cached worktree of the spec's base) and "after" (this tree).
import {
    copyFileSync,
    cpSync,
    existsSync,
    lstatSync,
    mkdirSync,
    readdirSync,
    readFileSync,
    realpathSync,
    rmSync,
    symlinkSync,
    unlinkSync,
} from 'node:fs';
import { basename, join } from 'node:path';
import { CACHE, sh } from './feature.mjs';

function link(from, to) {
    if (!existsSync(to)) symlinkSync(realpathSync(from), to);
}

/**
 * The "before" tree's vendor/: this tree's packages, linked one by one, but its own composer/ autoloader. A linked
 * vendor/ as a whole autoloads App\ from this tree's app/ (Composer resolves the link), so "before" would run the
 * branch's PHP against the base's database.
 */
function vendorFor(root, dir) {
    const vendor = join(dir, 'vendor');
    if (existsSync(vendor) && lstatSync(vendor).isSymbolicLink())
        unlinkSync(vendor); // left by an older kit
    if (existsSync(join(vendor, 'composer/autoload_real.php'))) return;
    const from = realpathSync(join(root, 'vendor'));
    rmSync(vendor, { recursive: true, force: true });
    mkdirSync(vendor);
    for (const name of readdirSync(from)) {
        if (name !== 'composer' && name !== 'autoload.php')
            symlinkSync(join(from, name), join(vendor, name));
    }
    cpSync(join(from, 'composer'), join(vendor, 'composer'), {
        recursive: true,
    });
    copyFileSync(join(from, 'autoload.php'), join(vendor, 'autoload.php'));
    sh('composer', ['dump-autoload', '--quiet'], { cwd: dir });
}

/** The "before" tree: a cached worktree of the base commit, with node_modules linked, vendor/ shared and assets built. */
export function beforeTree({ root, base }) {
    const sha = sh('git', ['rev-parse', base]);
    // Named after the main checkout, so every worktree of the repo shares the cache.
    const repo = basename(
        join(realpathSync(sh('git', ['rev-parse', '--git-common-dir'])), '..'),
    );
    const dir = join(CACHE, `${repo}-${sha.slice(0, 12)}`);
    const known = sh('git', ['worktree', 'list', '--porcelain']).includes(
        `worktree ${dir}\n`,
    );
    if (!known) {
        sh('git', ['worktree', 'prune']);
        rmSync(dir, { recursive: true, force: true });
        mkdirSync(CACHE, { recursive: true });
        sh('git', ['worktree', 'add', '--detach', dir, sha]);
    }
    link(join(root, 'node_modules'), join(dir, 'node_modules'));
    vendorFor(root, dir);
    if (!existsSync(join(dir, '.env')))
        copyFileSync(join(root, '.env'), join(dir, '.env'));
    if (!existsSync(join(dir, 'public/build/manifest.json'))) {
        console.log(`before: building assets of ${sha.slice(0, 7)}`);
        sh('npx', ['vp', 'build'], { cwd: dir, stdio: 'ignore' });
    }
    const lockDiffers =
        readFileSync(join(dir, 'composer.lock'), 'utf8') !==
        readFileSync(join(root, 'composer.lock'), 'utf8');
    if (lockDiffers)
        console.warn(
            "before: composer.lock differs from this tree; it runs with this tree's vendor/",
        );
    return { dir, ref: `${base} ${sha.slice(0, 7)}` };
}

/** The "after" tree: this one, uncommitted changes included. */
export function afterTree({ root }) {
    // With a Vite dev server for this tree (public/hot) the pages use it; otherwise build the assets.
    if (!existsSync(join(root, 'public/hot'))) {
        console.log('after: building assets');
        sh('npx', ['vp', 'build'], { cwd: root, stdio: 'ignore' });
    }
    const dirty = sh('git', ['status', '--porcelain', '--untracked-files=no'])
        ? ' + uncommitted changes'
        : '';
    return {
        dir: root,
        ref: `${sh('git', ['rev-parse', '--abbrev-ref', 'HEAD'])} ${sh('git', ['rev-parse', '--short', 'HEAD'])}${dirty}`,
    };
}

/** Step `clean`: remove the cached "before" worktrees of this repo. */
export function clean() {
    for (const line of sh('git', ['worktree', 'list', '--porcelain']).split(
        '\n',
    )) {
        const path = line.startsWith('worktree ') ? line.slice(9) : '';
        if (path.startsWith(CACHE)) {
            sh('git', ['worktree', 'remove', '--force', path]);
            console.log(`removed ${path}`);
        }
    }
    sh('git', ['worktree', 'prune']);
}
