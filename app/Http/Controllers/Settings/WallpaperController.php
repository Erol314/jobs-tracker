<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\UploadError;
use App\Support\WallpaperImage;
use App\Support\Wallpapers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The owner's own background picture (Settings → Appearance → Background). The upload is turned at once into a sharp
 * file and a small blurred one (WallpaperImage); the original is not kept.
 */
class WallpaperController extends Controller
{
    public const int MAX_BYTES = 10 * 1024 * 1024;

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            // GD holds the whole picture in memory, 4 bytes a pixel: the dimensions cap keeps that under ~270 MB.
            'file' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,webp',
                'max:'.(self::MAX_BYTES / 1024),
                'dimensions:max_width=8192,max_height=8192',
            ],
        ], [
            'file.uploaded' => UploadError::message($request->file('file')),
        ]);

        $file = $request->file('file');
        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages(['file' => 'The file failed to upload.']);
        }

        try {
            $files = WallpaperImage::make($file->getContent(), self::orientation($file));
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['file' => 'This picture could not be read. Try a JPEG or PNG.']);
        }

        // A new picture replaces everything in the folder, the pale copies of an older upload included.
        $user = self::user($request);
        Storage::disk('local')->deleteDirectory(dirname(Wallpapers::uploadPath($user->id, 'sharp')));
        foreach ($files as $name => $bytes) {
            Storage::disk('local')->put(Wallpapers::uploadPath($user->id, $name), $bytes);
        }

        return to_route('appearance.edit');
    }

    public function show(Request $request, string $file): BinaryFileResponse
    {
        $path = Wallpapers::uploadPath(self::user($request)->id, $file);
        abort_unless(Storage::disk('local')->exists($path), 404);

        // The URL carries the file's hash (Wallpapers::urls), so the browser may keep it for good.
        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ]);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Storage::disk('local')->deleteDirectory(dirname(Wallpapers::uploadPath(self::user($request)->id, 'sharp')));

        return to_route('appearance.edit');
    }

    private static function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /** Which way up a phone photo was taken (EXIF), so it is not shown on its side; 1 = as stored. */
    private static function orientation(UploadedFile $file): int
    {
        $path = $file->getRealPath();
        $hasExif = in_array($file->getMimeType(), ['image/jpeg', 'image/webp'], true);
        if (! $hasExif || $path === false || ! function_exists('exif_read_data')) {
            return 1;
        }
        $exif = @exif_read_data($path);

        return is_array($exif) && is_int($exif['Orientation'] ?? null) ? $exif['Orientation'] : 1;
    }
}
