<?php

namespace App\Models;

use App\Jobs\InspectReadyVideo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReadyVideo extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['property_ids' => 'array', 'media_info' => 'array', 'contains_price' => 'boolean', 'contains_contact' => 'boolean'];
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(ReadyVideoCampaign::class);
    }

    protected static function booted(): void
    {
        static::saving(function (self $video): void {
            $video->property_ids = array_values(array_unique(array_map('intval', $video->property_ids ?? [])));
            if (! preg_match('~^ready-videos/originals/[a-zA-Z0-9_-]+\.mp4$~', (string) $video->storage_key)
                || ($video->thumbnail_key && ! preg_match('~^ready-videos/thumbnails/[a-zA-Z0-9_-]+\.(?:jpe?g|png)$~i', $video->thumbnail_key))) {
                throw new \DomainException('Gunakan file yang diunggah melalui modul Video Siap Posting.');
            }
        });
        static::creating(function (self $video): void {
            $video->status = 'validating';
            $video->sha256 = null;
            $video->created_by ??= auth()->id();
        });
        static::updating(function (self $video): void {
            if ($video->isDirty(['storage_key', 'thumbnail_key', 'scope', 'property_ids', 'contains_price', 'contains_contact']) && $video->campaigns()->exists()) {
                throw new \DomainException('Video yang sudah digunakan bersifat immutable. Unggah versi baru.');
            }
            if ($video->isDirty('storage_key')) {
                $video->status = 'validating';
                $video->sha256 = null;
            }
        });
        static::saved(function (self $video): void {
            if ($video->wasRecentlyCreated || $video->wasChanged('storage_key')) {
                InspectReadyVideo::dispatch($video->id)->afterCommit();
            }
        });
    }
}
