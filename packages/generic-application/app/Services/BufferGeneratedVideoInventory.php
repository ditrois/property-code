<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** A durable owner record exists before an object can reach storage. */
class BufferGeneratedVideoInventory
{
    public function reserve(string $disk, string $key, string $localPath): int
    {
        if (BufferGeneratedVideoRetention::generatedKey($key) !== $key) {
            throw new RuntimeException('Only generated Buffer video keys may be registered.');
        }
        $size = filesize($localPath);
        $hash = hash_file('sha256', $localPath);
        if ($size === false || $hash === false) {
            throw new RuntimeException('Cannot identify the encoded video before upload.');
        }

        // Unique location: never overwrite an earlier render or its ownership.
        return DB::table('buffer_generated_videos')->insertGetId([
            'disk' => $disk, 'video_key' => $key, 'origin' => 'generated',
            'state' => 'uploading', 'bytes' => $size, 'sha256' => $hash,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function ready(int $id): void
    {
        DB::table('buffer_generated_videos')->where('id', $id)->update([
            'state' => 'ready', 'uploaded_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function failed(int $id): void
    {
        DB::table('buffer_generated_videos')->where('id', $id)->update(['state' => 'upload_failed', 'updated_at' => now()]);
    }

    /** Discovered legacy files are tracked for review, never declared disposable. */
    public function discover(Filesystem $storage, string $disk, bool $dryRun): array
    {
        $known = DB::table('buffer_generated_videos')->where('disk', $disk)->whereNull('deleted_at')->pluck('video_key')->flip();
        $discovered = [];
        foreach ($storage->files('buffer/video') as $key) {
            if (BufferGeneratedVideoRetention::generatedKey($key) !== $key || $known->has($key)) {
                continue;
            }
            $discovered[] = $key;
            if (! $dryRun) {
                $attributes = [
                    'disk' => $disk, 'video_key' => $key, 'origin' => 'legacy', 'state' => 'review',
                    'bytes' => $storage->size($key),
                    'storage_modified_at' => CarbonImmutable::createFromTimestampUTC($storage->lastModified($key)),
                    'created_at' => now(), 'updated_at' => now(),
                ];
                // insertOrIgnore also tolerates a renderer registering concurrently.
                DB::table('buffer_generated_videos')->insertOrIgnore($attributes);
                // A file at a tombstoned location is a new unknown object. Never
                // let the old deletion receipt make it eligible for deletion.
                DB::table('buffer_generated_videos')->where('disk', $disk)->where('video_key', $key)->whereNotNull('deleted_at')
                    ->update(['origin' => 'legacy', 'state' => 'review', 'sha256' => null, 'deleted_at' => null, 'uploaded_at' => null,
                        'bytes' => $attributes['bytes'], 'storage_modified_at' => $attributes['storage_modified_at'], 'updated_at' => now()]);
            }
        }

        return $discovered;
    }

    /** Only new, app-owned renders with no delivery attempt may expire by age. */
    public function unusedReadyAt(object $row, Filesystem $disk): ?CarbonImmutable
    {
        if ($row->origin !== 'generated' || $row->deleted_at !== null || ! $row->sha256) {
            return null;
        }
        $created = CarbonImmutable::parse($row->uploaded_at ?? $row->created_at);
        if ($created->addHour()->isFuture()) {
            return null;
        }
        if (! $disk->exists($row->video_key)) {
            return $created;
        }
        $modified = CarbonImmutable::createFromTimestampUTC($disk->lastModified($row->video_key));
        if ($modified->addHour()->isFuture() || $disk->size($row->video_key) !== (int) $row->bytes) {
            return null;
        }
        $stream = $disk->readStream($row->video_key);
        if (! is_resource($stream)) {
            throw new RuntimeException('Cannot verify an abandoned generated video.');
        }
        try {
            $hash = hash_init('sha256');
            $bytes = hash_update_stream($hash, $stream);
            if ($bytes !== (int) $row->bytes || ! hash_equals($row->sha256, hash_final($hash))) {
                return null;
            }
        } finally {
            fclose($stream);
        }

        return $created->isAfter($modified) ? $created : $modified;
    }
}
