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
