<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\WallpaperImage;
use App\Support\Wallpapers;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

/** A JPEG with pure black, pure white and bright colour in it. */
function harshPicture(int $width = 400, int $height = 300): string
{
    $image = imagecreatetruecolor($width, $height);
    if ($image === false) {
        throw new RuntimeException('GD could not make a picture.');
    }
    [$black, $white, $red] = [
        (int) imagecolorallocate($image, 0, 0, 0),
        (int) imagecolorallocate($image, 255, 255, 255),
        (int) imagecolorallocate($image, 255, 0, 0),
    ];
    imagefilledrectangle($image, 0, 0, intdiv($width, 3), $height, $black);
    imagefilledrectangle($image, intdiv($width, 3), 0, $width, $height, $white);
    imagefilledellipse($image, intdiv($width * 2, 3), intdiv($height, 2), 80, 80, $red);
    ob_start();
    imagejpeg($image, null, 90);

    return (string) ob_get_clean();
}

/**
 * The darkest and brightest colour channel in a picture, 0–255.
 *
 * @return array{int, int}
 */
function channelRange(string $bytes): array
{
    $image = imagecreatefromstring($bytes);
    expect($image)->not->toBeFalse();
    [$low, $high] = [255, 0];
    for ($y = 0; $y < imagesy($image); $y += 3) {
        for ($x = 0; $x < imagesx($image); $x += 3) {
            $rgb = imagecolorat($image, $x, $y);
            foreach ([($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF] as $channel) {
                [$low, $high] = [min($low, $channel), max($high, $channel)];
            }
        }
    }

    return [$low, $high];
}

it('keeps an uploaded picture sharp and its colours as they are, with a small blurred copy', function () {
    $this->post('/settings/appearance/wallpaper', [
        'file' => UploadedFile::fake()->createWithContent('photo.jpg', harshPicture()),
    ])->assertRedirect('/settings/appearance');

    $disk = Storage::disk('local');
    $sharp = imagecreatefromstring((string) $disk->get(Wallpapers::uploadPath($this->user->id, 'sharp')));
    $frost = imagecreatefromstring((string) $disk->get(Wallpapers::uploadPath($this->user->id, 'frost')));
    [$low, $high] = channelRange((string) $disk->get(Wallpapers::uploadPath($this->user->id, 'sharp')));

    expect([imagesx($sharp), imagesy($sharp)])->toBe([400, 300])
        ->and($low)->toBeLessThan(10)
        ->and($high)->toBeGreaterThan(245)
        ->and(imagesx($frost))->toBe(640);
});

it('shrinks a big picture to 2560 pixels on its longest side', function () {
    $files = WallpaperImage::make(harshPicture(1200, 3200));
    $image = imagecreatefromstring($files['sharp']);

    expect([imagesx($image), imagesy($image)])->toBe([960, 2560]);
});

it('turns a phone photo upright by its EXIF orientation', function () {
    $files = WallpaperImage::make(harshPicture(400, 200), 6);
    $image = imagecreatefromstring($files['sharp']);

    expect($image)->not->toBeFalse()
        ->and(imagesy($image))->toBeGreaterThan(imagesx($image));
});

it('asks again for a picture uploaded before sharp ones were kept, and replaces it', function () {
    $disk = Storage::disk('local');
    $disk->put(Wallpapers::uploadPath($this->user->id, 'light'), 'old');
    $disk->put(Wallpapers::uploadPath($this->user->id, 'dark'), 'old');

    $this->get('/settings/appearance')->assertInertia(fn ($assert) => $assert
        ->where('oldUpload', true)
        ->where('upload', null));

    $this->post('/settings/appearance/wallpaper', [
        'file' => UploadedFile::fake()->createWithContent('photo.jpg', harshPicture()),
    ]);

    expect($disk->allFiles())->toEqualCanonicalizing([
        Wallpapers::uploadPath($this->user->id, 'sharp'),
        Wallpapers::uploadPath($this->user->id, 'frost'),
    ]);
    $this->get('/settings/appearance')->assertInertia(fn ($assert) => $assert->where('oldUpload', false));
});

it('refuses a file that is no picture', function () {
    $this->post('/settings/appearance/wallpaper', [
        'file' => UploadedFile::fake()->createWithContent('notes.txt', 'not a picture'),
    ])->assertSessionHasErrors('file');

    expect(Wallpapers::hasUpload($this->user->id))->toBeFalse();
});

it('serves the owner their picture as WebP, and nothing before an upload', function () {
    $this->get('/settings/appearance/wallpaper/sharp')->assertNotFound();

    $this->post('/settings/appearance/wallpaper', [
        'file' => UploadedFile::fake()->createWithContent('photo.jpg', harshPicture()),
    ]);

    foreach (['sharp', 'frost'] as $file) {
        $this->get("/settings/appearance/wallpaper/{$file}")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/webp');
    }
    $this->get('/settings/appearance/wallpaper/light')->assertNotFound();
});

it('shows the uploaded picture once picked, and the default preset after it is removed', function () {
    $this->post('/settings/appearance/wallpaper', [
        'file' => UploadedFile::fake()->createWithContent('photo.jpg', harshPicture()),
    ]);

    $page = fn () => $this->withUnencryptedCookie('theme', (string) wallpaperTheme())
        ->withUnencryptedCookie('wallpaper', Wallpapers::UPLOAD)
        ->get('/settings/appearance');

    $page()->assertSee(route('appearance.wallpaper.show', ['file' => 'sharp']), false)
        ->assertSee('--app-wallpaper-frost-dark: url('.route('appearance.wallpaper.show', ['file' => 'frost']), false)
        ->assertInertia(fn ($assert) => $assert
            ->where('wallpaper', Wallpapers::UPLOAD)
            ->where('upload.light', fn (string $url) => str_contains($url, '/settings/appearance/wallpaper/sharp'))
            ->where('upload.dark', fn (string $url) => str_contains($url, '/settings/appearance/wallpaper/sharp')));

    $this->delete('/settings/appearance/wallpaper')->assertRedirect('/settings/appearance');

    expect(Storage::disk('local')->allFiles())->toBe([]);
    $page()->assertDontSee('/settings/appearance/wallpaper/sharp', false)
        ->assertInertia(fn ($assert) => $assert
            ->where('wallpaper', array_key_first(Wallpapers::presets()) ?? Wallpapers::NONE)
            ->where('upload', null));
})->skip(fn () => wallpaperTheme() === null, 'no wallpaper theme');

it('keeps guests out', function () {
    auth()->logout();

    $this->post('/settings/appearance/wallpaper')->assertRedirect('/login');
    $this->get('/settings/appearance/wallpaper/sharp')->assertRedirect('/login');
});
