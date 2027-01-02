// The visitor's data lives in /jobs-tracker-demo, kept in IndexedDB (keep in sync with ../env): the database, and the
// uploaded files (storage/app/private is linked there). The database is the demo database made at build time (already
// migrated): copied on the first visit, and again after each new build or a reset, so everyone starts on fresh demo
// data. No artisan runs in the browser: the console loads the schedule, which looks for the php program, and a tab
// cannot start programs.
const SETUP = `
$dir = '/jobs-tracker-demo';
$files = "$dir/files";
$private = '/app/storage/app/private';
$fresh = @file_get_contents('/app/build-id') !== @file_get_contents("$dir/build-id");
$clear = function (string $path) use (&$clear): void {
    foreach (is_dir($path) && ! is_link($path) ? array_diff(scandir($path), ['.', '..']) : [] as $name) {
        $clear("$path/$name");
    }
    is_dir($path) && ! is_link($path) ? rmdir($path) : @unlink($path);
};
if ($fresh) {
    $clear($files);
    copy('/app/database/demo-seed.sqlite', "$dir/database.sqlite") or exit('no database');
    copy('/app/build-id', "$dir/build-id") or exit('no build id');
}
is_dir($files) || mkdir($files, 0777, true);
if (! is_link($private)) {
    $clear($private);
    symlink($files, $private) or exit('no link to the files');
}
echo $fresh ? 'fresh' : 'kept';
`;

export async function start(php) {
    const { stdout } = await php.runCode(SETUP);
    if (stdout !== 'fresh' && stdout !== 'kept')
        throw new Error(`Could not prepare the demo data: ${stdout}`);
}

export async function reset(php) {
    await php.runCode(`@unlink('/jobs-tracker-demo/build-id');`);
}
