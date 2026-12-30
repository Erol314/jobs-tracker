<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Symfony\Component\Finder\SplFileInfo;

/**
 * Stops the app while a migration in the code has not run on the database. SQLite reads an unknown "column" as a
 * string, so code that needs a new column would not fail but read wrong data: every company looked blocked once, and
 * discovery would have dropped all their postings.
 */
final class PendingMigrations
{
    /** The app's own commands that read or change data; migrate and the other framework commands stay free. */
    private const string GUARDED_COMMANDS = '/^(jobs|mail|ai):/';

    /** Refuse the app's commands and queued jobs while migrations are pending; pages use the middleware. */
    public static function guard(): void
    {
        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            if (preg_match(self::GUARDED_COMMANDS, $event->command) === 1) {
                self::refuse();
            }
        });
        Queue::before(fn () => self::refuse());
    }

    /**
     * Asks the database only when the migrations folder changed since the last clean check (like Rails' CheckPending):
     * a stamp file per database carries the folder's mtime, so a normal request costs two stat calls. A database
     * restored from an older backup is not noticed until the folder changes again.
     */
    public static function refuse(): void
    {
        $folder = database_path('migrations');
        $stamp = storage_path('framework/migrations-checked-'
            .sha1(config()->string('database.default').(string) config('database.connections.sqlite.database')));
        clearstatcache();
        $changed = filemtime($folder);
        if ($changed !== false && @filemtime($stamp) === $changed) {
            return;
        }

        $pending = self::names();
        if ($pending === [] && $changed !== false) {
            touch($stamp, $changed);
        }
        if ($pending !== []) {
            throw new RuntimeException(sprintf(
                'The database misses %d migration(s): %s. Run `php artisan migrate` (back up database.sqlite first).',
                count($pending), implode(', ', $pending),
            ));
        }
    }

    /** @return list<string> migration files that have not run, by name */
    public static function names(): array
    {
        $files = array_map(
            fn (SplFileInfo $file) => $file->getFilenameWithoutExtension(),
            File::files(database_path('migrations')),
        );
        /** @var list<string> $ran */
        $ran = DB::table(config()->string('database.migrations.table'))->pluck('migration')->all();

        return array_values(array_diff($files, $ran));
    }
}
