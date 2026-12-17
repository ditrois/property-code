<?php

namespace App\Support;

use Filament\Forms\Components\FileUpload;

/** Private document previews must never fall back to an unsigned public URL. */
class PrivateMediaUpload
{
    public static function configure(FileUpload $field, string $directory): FileUpload
    {
        return $field
            ->disk(media_disk_name('private'))
            ->directory($directory)
            ->visibility('private')
            ->preventFilePathTampering()
            // Keep legacy absolute references intact when a form is saved.
            ->fetchFileInformation(false)
            ->getUploadedFileUsing(function (string $file) use ($directory): ?array {
                $key = MediaStorage::ownedKey($file);
                if (! $key || ! str_starts_with($key, $directory.'/') || ! MediaStorage::isPrivateKey($key)) {
                    return null;
                }

                // Signing is local; opening an edit form must not HEAD every file.
                return [
                    'name' => basename($key),
                    'size' => 0,
                    'type' => null,
                    'url' => media_disk('private')->temporaryUrl($key, now()->addMinutes(5)),
                ];
            });
    }
}
