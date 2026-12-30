<?php

declare(strict_types=1);

use App\Support\UploadError;
use Illuminate\Http\UploadedFile;

it('formats byte sizes cleanly', function () {
    expect(UploadError::formatBytes(512))->toBe('512 B')
        ->and(UploadError::formatBytes(1024))->toBe('1 KB')
        ->and(UploadError::formatBytes(1536))->toBe('1.5 KB')
        ->and(UploadError::formatBytes(2 * 1024 * 1024))->toBe('2 MB')
        ->and(UploadError::formatBytes(2560 * 1024))->toBe('2.5 MB');
});

it('reads PHP ini byte directives', function () {
    expect(UploadError::iniBytes('nonexistent_upload_directive'))->toBe(0)
        ->and(UploadError::iniBytes('upload_max_filesize'))->toBeGreaterThanOrEqual(0)
        ->and(UploadError::iniBytes('post_max_size'))->toBeGreaterThanOrEqual(0);
});

it('computes the effective server upload limit with post_max_size headroom', function () {
    $tenMb = 10 * 1024 * 1024;
    $eightMb = 8 * 1024 * 1024;
    $twoMb = 2 * 1024 * 1024;

    expect(UploadError::effectiveServerLimit($tenMb, $eightMb))
        ->toBe($eightMb - UploadError::POST_OVERHEAD_BYTES)
        ->and(UploadError::effectiveServerLimit($twoMb, $eightMb))->toBe($twoMb)
        ->and(UploadError::effectiveServerLimit(0, 0))->toBeNull();

    $expected = UploadError::effectiveServerLimit(
        UploadError::iniBytes('upload_max_filesize'),
        UploadError::iniBytes('post_max_size'),
    );
    expect(UploadError::serverLimitBytes())->toBe($expected)
        ->and(UploadError::tooLargeMessage())
        ->toContain('too large')
        ->not->toContain('php.ini');
});

it('returns a clear message for each PHP upload error code', function () {
    $path = tempFile('upload-err');
    file_put_contents($path, 'x');

    $cases = [
        [UPLOAD_ERR_INI_SIZE, 'too large'],
        [UPLOAD_ERR_FORM_SIZE, 'too large'],
        [UPLOAD_ERR_PARTIAL, 'interrupted'],
        [UPLOAD_ERR_NO_FILE, 'No file was received'],
        [UPLOAD_ERR_NO_TMP_DIR, 'store the upload temporarily'],
        [UPLOAD_ERR_CANT_WRITE, 'could not save'],
        [UPLOAD_ERR_EXTENSION, 'rejected this file upload'],
    ];

    foreach ($cases as [$code, $expected]) {
        $file = new UploadedFile($path, 'Resume.pdf', 'application/pdf', $code, true);
        expect(UploadError::message($file))
            ->toContain($expected)
            ->not->toContain('php.ini')
            ->not->toContain('upload_max_filesize');
    }

    $valid = new UploadedFile($path, 'Resume.pdf', 'application/pdf', UPLOAD_ERR_OK, true);
    expect(UploadError::message($valid))->toBe('The file failed to upload.')
        ->and(UploadError::message(null))->toBe('The file failed to upload.');

    @unlink($path);
});
