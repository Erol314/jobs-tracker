<?php

namespace App\Http;

use Symfony\Component\HttpFoundation\File\UploadedFile;

class UploadError
{
    public const int MAX_CV_BYTES = 10 * 1024 * 1024;

    public const int POST_OVERHEAD_BYTES = 128 * 1024;

    public const int MIN_SERVE_UPLOAD_BYTES = 12 * 1024 * 1024;

    public const int MIN_SERVE_POST_BYTES = 16 * 1024 * 1024;

    public static function iniBytes(string $directive): int
    {
        $raw = ini_get($directive);
        if ($raw === false) {
            return 0;
        }

        $value = trim($raw);
        if ($value === '') {
            return 0;
        }

        $number = (int) $value;
        if ($number <= 0) {
            return 0;
        }

        $unit = strtoupper(substr($value, -1));

        return match ($unit) {
            'T' => $number * 1024 ** 4,
            'G' => $number * 1024 ** 3,
            'M' => $number * 1024 ** 2,
            'K' => $number * 1024,
            default => $number,
        };
    }

    public static function effectiveServerLimit(int $uploadMax, int $postMax): ?int
    {
        $limits = [];

        if ($uploadMax > 0) {
            $limits[] = $uploadMax;
        }

        if ($postMax > 0) {
            $limits[] = $postMax > self::POST_OVERHEAD_BYTES
                ? $postMax - self::POST_OVERHEAD_BYTES
                : $postMax;
        }

        return $limits === [] ? null : min($limits);
    }

    public static function serverLimitBytes(): ?int
    {
        return self::effectiveServerLimit(
            self::iniBytes('upload_max_filesize'),
            self::iniBytes('post_max_size'),
        );
    }

    public static function postTooLargeMessage(): string
    {
        $limit = self::serverLimitBytes();
        if ($limit === null) {
            return 'This file is too large. Try a smaller file.';
        }

        return 'This file is too large (max '.self::formatBytes($limit).'). Try a smaller file.';
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes >= 1024 * 1024) {
            return $bytes % (1024 * 1024) === 0
                ? ($bytes / (1024 * 1024)).' MB'
                : number_format($bytes / (1024 * 1024), 1).' MB';
        }

        if ($bytes >= 1024) {
            return $bytes % 1024 === 0
                ? ($bytes / 1024).' KB'
                : number_format($bytes / 1024, 1).' KB';
        }

        return "{$bytes} B";
    }

    public static function message(mixed $file): string
    {
        if (! $file instanceof UploadedFile || $file->isValid()) {
            return 'The file failed to upload.';
        }

        return match ($file->getError()) {
            UPLOAD_ERR_INI_SIZE => self::iniSizeMessage(),
            UPLOAD_ERR_FORM_SIZE => 'This file is too large. Try a smaller file.',
            UPLOAD_ERR_PARTIAL => 'The upload was interrupted before finishing. Try again.',
            UPLOAD_ERR_NO_FILE => 'No file was received.',
            UPLOAD_ERR_NO_TMP_DIR => 'The server could not store the upload temporarily. Try again later.',
            UPLOAD_ERR_CANT_WRITE => 'The server could not save the uploaded file. Try again later.',
            UPLOAD_ERR_EXTENSION => 'The server rejected this file upload.',
            default => 'The file could not be uploaded. Try again.',
        };
    }

    private static function iniSizeMessage(): string
    {
        $bytes = self::iniBytes('upload_max_filesize');
        if ($bytes <= 0) {
            return 'This file is too large. Try a smaller file.';
        }

        $limit = self::formatBytes($bytes);

        return "This file is too large (max {$limit}). Try a smaller file.";
    }
}
