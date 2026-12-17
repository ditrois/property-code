<?php

namespace App\Jobs;

use App\Models\ReadyVideo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Symfony\Component\Process\Process;

class InspectReadyVideo implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 180;

    public string $storageKey;

    public function __construct(public int $videoId)
    {
        $this->storageKey = ReadyVideo::findOrFail($videoId)->storage_key;
    }

    public function handle(): void
    {
        $video = ReadyVideo::find($this->videoId);
        if (! $video || $video->status !== 'validating' || $video->storage_key !== $this->storageKey) {
            return;
        }
        $temp = null;
        $input = null;
        $output = null;
        try {
            if (! preg_match('~^ready-videos/originals/[a-zA-Z0-9_-]+\.mp4$~', $video->storage_key)) {
                throw new \RuntimeException('Hanya file MP4 unggahan modul ini yang diizinkan.');
            }
            $disk = media_disk();
            if ($disk->size($video->storage_key) > 100 * 1024 * 1024) {
                throw new \RuntimeException('Batas unggahan 100 MB.');
            }
            $temp = tempnam(sys_get_temp_dir(), 'ready-video-');
            $input = $disk->readStream($video->storage_key);
            $output = fopen($temp, 'wb');
            if (! is_resource($input) || ! is_resource($output)) {
                throw new \RuntimeException('File unggahan tidak dapat dibaca.');
            }
            $bytes = stream_copy_to_stream($input, $output, 100 * 1024 * 1024 + 1);
            fclose($output);
            $output = null;
            if (! $bytes || $bytes > 100 * 1024 * 1024) {
                throw new \RuntimeException('Ukuran file tidak valid.');
            }
            $probe = new Process([config('services.ffmpeg.ffprobe_path', '/usr/bin/ffprobe'), '-v', 'error', '-show_format', '-show_streams', '-of', 'json', $temp]);
            $probe->setTimeout(60)->mustRun();
            $info = json_decode($probe->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            $stream = collect($info['streams'] ?? [])->firstWhere('codec_type', 'video');
            $audio = collect($info['streams'] ?? [])->where('codec_type', 'audio');
            $duration = (float) data_get($info, 'format.duration', 0);
            $fps = explode('/', $stream['avg_frame_rate'] ?? '0/1');
            $fps = (float) $fps[0] / max(1, (float) ($fps[1] ?? 1));
            if (! str_contains((string) data_get($info, 'format.format_name'), 'mp4')
                || ($stream['codec_name'] ?? '') !== 'h264' || ! is_finite($duration) || $duration <= 0 || $duration > 900
                || ! in_array($stream['pix_fmt'] ?? '', ['yuv420p', 'yuvj420p'], true) || $fps <= 0 || $fps > 60
                || $audio->contains(fn ($s) => ($s['codec_name'] ?? '') !== 'aac')
                || ($stream['width'] ?? 0) < 240 || ($stream['height'] ?? 0) < 240
                || ($stream['width'] ?? 0) * ($stream['height'] ?? 0) > 8294400) {
                throw new \RuntimeException('Gunakan MP4 H.264 dengan audio AAC opsional, durasi maksimal 15 menit dan resolusi minimal 240px.');
            }
            // Validation only: no transcoding, overlays, audio edits or original deletion.
            ReadyVideo::whereKey($video->id)->where('storage_key', $this->storageKey)->where('status', 'validating')
                ->update(['status' => 'ready', 'sha256' => hash_file('sha256', $temp),
                    'media_info' => json_encode(['duration' => $duration, 'width' => $stream['width'], 'height' => $stream['height'], 'bytes' => $bytes]), 'error' => null]);
        } catch (\Throwable $e) {
            ReadyVideo::whereKey($video->id)->where('storage_key', $this->storageKey)->where('status', 'validating')
                ->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1500)]);
        } finally {
            if (is_resource($input)) {
                fclose($input);
            }
            if (is_resource($output)) {
                fclose($output);
            }
            if ($temp && is_file($temp)) {
                unlink($temp);
            }
        }
    }

    public function failed(?\Throwable $e): void
    {
        ReadyVideo::whereKey($this->videoId)->where('storage_key', $this->storageKey)->where('status', 'validating')
            ->update(['status' => 'failed', 'error' => 'Validasi terhenti; periksa file sebelum mencoba ulang.']);
    }
}
