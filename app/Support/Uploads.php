<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Event covers and invitation cards live on the disk named by UPLOADS_DISK:
 * "public" (storage/app/public, the default) or "s3".
 */
class Uploads
{
    public const MAX_CARD_TEMPLATE_KB = 500;

    public const MAX_CARD_IMAGE_MB = 5;

    public const MAX_CARD_IMAGE_KB = 5120;

    public static function cardTemplateValidationRules(): string
    {
        return 'nullable|image|mimes:jpg,jpeg,png,webp|max:'.self::MAX_CARD_TEMPLATE_KB;
    }

    /** @return array<string, string> */
    public static function cardTemplateValidationMessages(string $field = 'card_template_image'): array
    {
        return [
            "{$field}.uploaded" => 'The card template image failed to upload. Please choose a JPG, PNG, or WEBP file of 500 KB or less.',
            "{$field}.max" => 'The card template image must not exceed '.self::MAX_CARD_TEMPLATE_KB.' KB.',
        ];
    }

    public static function cardImageValidationRules(): string
    {
        return 'nullable|image|mimes:jpg,jpeg,png,webp|max:'.self::MAX_CARD_IMAGE_KB;
    }

    /** @return array<string, string> */
    public static function cardImageValidationMessages(string $field = 'card_image'): array
    {
        $phpLimit = ini_get('upload_max_filesize') ?: 'unknown';

        return [
            "{$field}.uploaded" => 'The card image could not be uploaded. Keep files under '.self::MAX_CARD_IMAGE_MB." MB (server PHP upload_max_filesize is currently {$phpLimit}).",
            "{$field}.max" => 'The card image may not be larger than '.self::MAX_CARD_IMAGE_MB.' MB.',
        ];
    }

    public static function diskName(): string
    {
        return (string) config('filesystems.uploads', 'public');
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(self::diskName());
    }

    public static function store(UploadedFile $file, string $directory): string
    {
        $path = $file->store($directory, self::diskName());

        if (! $path) {
            throw new RuntimeException('Could not save the upload to the ['.self::diskName().'] disk.');
        }

        return $path;
    }

    public static function delete(?string $path): void
    {
        if ($path) {
            self::disk()->delete($path);
        }
    }

    public static function url(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return self::diskName() === 'public'
            ? asset('storage/'.$path)
            : self::disk()->url($path);
    }
}
