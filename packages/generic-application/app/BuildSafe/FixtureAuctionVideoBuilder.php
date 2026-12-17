<?php

declare(strict_types=1);

namespace App\BuildSafe;

use Closure;
use Illuminate\Support\Facades\Storage;
use LogicException;

final class FixtureAuctionVideoBuilder
{
    public ?Closure $onRender = null;

    public array $renders = [];

    public function buildFromSources(
        array $photos,
        array $other,
        array $overlay,
        ?string $watermark,
        string $label,
        ?string $audio,
    ): string {
        if ($photos !== ['property/photos/synthetic-auction-publish.png'] || $other !== []
            || ! str_starts_with($overlay[0] ?? '', 'Synthetic Publish ')
            || ! preg_match('/^lelang-[1-9][0-9]*$/', $label) || $watermark !== null || $audio !== null) {
            throw new LogicException('Unexpected input outside the synthetic renderer.');
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($photos[0]) || $disk->getConfig()['driver'] !== 'local') {
            throw new LogicException('Video proof requires a synthetic photo on the local filesystem.');
        }

        $this->renders[] = $label;
        $key = 'fixture-publish/'.$label.'.mp4';
        $disk->put($key, 'synthetic rendered video, no external process');
        if ($this->onRender !== null) {
            $callback = $this->onRender;
            $this->onRender = null;
            $callback();
        }

        return $key;
    }
}
