// One side's app: a free port, its own demo database with the spec's states, and `php artisan serve`.
import { spawn } from 'node:child_process';
import { createServer } from 'node:net';
import { join } from 'node:path';
import { sh } from './feature.mjs';

export const freePort = () =>
    new Promise((resolve) => {
        const s = createServer();
        s.listen(0, '127.0.0.1', () => {
            const { port } = s.address();
            s.close(() => resolve(port));
        });
    });

export function sideEnv(dir, port) {
    return {
        ...process.env,
        DB_CONNECTION: 'demo',
        DEMO_DATABASE: join(dir, 'database/demo.sqlite'),
        APP_URL: `http://127.0.0.1:${port}`,
        SESSION_COOKIE: 'jobs_tracker_ui_changes_session',
    };
}

/** demo:reset, then the spec's named states; a base without demo:state gets them from this tree's code. */
export function seed({ root, spec }, dir, env) {
    const artisan = (cwd, ...a) =>
        sh('php', ['artisan', ...a], { cwd, env, stdio: 'pipe' });
    artisan(dir, 'demo:reset');
    if (!spec.seed?.length) return;
    try {
        artisan(dir, 'demo:state', ...spec.seed);
    } catch (error) {
        if (dir === root) throw error;
        console.warn(
            "before: base has no demo:state for these states; adding them with this tree's code",
        );
        artisan(root, 'demo:state', ...spec.seed);
    }
}

/** Starts the app and waits until /login answers; returns a function that stops it. */
export async function serve(dir, env, port) {
    const server = spawn(
        'php',
        [
            'artisan',
            'serve',
            '--host=127.0.0.1',
            `--port=${port}`,
            '--no-reload',
        ],
        { cwd: dir, env, stdio: 'ignore', detached: true },
    );
    for (let i = 0; i < 100; i++) {
        try {
            if ((await fetch(`http://127.0.0.1:${port}/login`)).ok) break;
        } catch {
            // not up yet
        }
        await new Promise((r) => setTimeout(r, 200));
    }
    return () => {
        try {
            if (server.pid) process.kill(-server.pid);
        } catch {
            // already gone
        }
    };
}
