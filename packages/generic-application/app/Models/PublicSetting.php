<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PublicSetting extends Model
{
    public const JASA_KONTRAKTOR_IMAGES = 'jasa_kontraktor_images';

    public const JASA_KONTRAKTOR_IMAGE_FILES = 'jasa_kontraktor_image_files';

    protected $fillable = ['key', 'value'];

    public static function valueFor(string $key): ?string
    {
        return self::query()->where('key', $key)->value('value');
    }

    public static function put(string $key, ?string $value): void
    {
        self::query()->updateOrCreate(
            ['key' => $key],
            ['value' => filled($value) ? trim((string) $value) : null],
        );
    }
}
