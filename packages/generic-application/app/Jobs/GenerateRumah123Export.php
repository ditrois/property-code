<?php

namespace App\Jobs;

use App\Models\Property;
use App\BuildSafe\Exports\FixtureIssueCreator as GitHubIssueCreator;
use App\BuildSafe\Exports\Rumah123UploadOutbox;
use App\Services\Rumah123ExportBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Build Rumah123 Mass Upload zip(s) and file a GitHub issue with the
 * download links assigned to the AI task operator (synthetic recipient).
 *
 * Two modes:
 *   - $propertyId = null → bulk: every Property where posted_on_rumah123_at IS NULL
 *   - $propertyId = N    → single property (used by the auto-publish trigger)
 */
class GenerateRumah123Export implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(
        public ?int $propertyId = null,
        public ?int $requestedByUserId = null,
    ) {}

    public function handle(Rumah123ExportBuilder $builder, GitHubIssueCreator $github): void
    {
        $properties = $this->loadProperties();

        if ($properties->isEmpty()) {
            Log::info('GenerateRumah123Export: nothing to export', [
                'mode' => $this->propertyId ? "single:{$this->propertyId}" : 'bulk',
            ]);

            return;
        }

        app(Rumah123UploadOutbox::class)->run($properties, fn ($selected) => $this->prepareExport($selected, $builder), $github);
    }

    protected function prepareExport(Collection $properties, Rumah123ExportBuilder $builder): ?array
    {
        $localBase = storage_path('app/rumah123-export-'.Str::uuid()->toString());
        mkdir($localBase, 0775, true);

        try {
            try {
                $zips = $builder->build($properties, $localBase, persistResolvedArea: false);
            } catch (ValidationException $exception) {
                // Missing business facts block this export, not the Property
                // save that may have dispatched it on a synchronous queue.
                Log::warning('GenerateRumah123Export: blocked by incomplete source data', [
                    'property_ids' => $properties->pluck('id')->all(),
                    'errors' => $exception->errors(),
                ]);

                return null;
            }

            $uploaded = $this->uploadZips($zips);

            $expiresAt = now()->addDays(7);
            $files = array_map(fn ($z) => [
                'filename' => basename($z['s3_path']),
                'url' => media_disk('private')->temporaryUrl($z['s3_path'], $expiresAt),
                'bytes' => $z['bytes'],
                'properties' => $z['properties'],
            ], $uploaded);

            return ['title' => $this->issueTitle($properties), 'body' => $this->issueBody($properties, $files, $expiresAt),
                'expires_at' => $expiresAt->utc()->toIso8601String()];
        } finally {
            $this->cleanup($localBase);
        }
    }

    /**
     * @return Collection<int,Property>
     */
    protected function loadProperties()
    {
        // Only Published properties ever make it into a Rumah123 export.
        // The auto-trigger already enforces this on the create/update side;
        // we repeat it here as a belt-and-braces guarantee for any path
        // (bulk button, manual dispatch).
        $query = Property::query()
            ->where('status', 'Published')
            ->whereNull('posted_on_rumah123_at')
            ->with(['category', 'location.rumah123Area'])
            ->orderBy('id');

        if ($this->propertyId !== null) {
            return $query->whereKey($this->propertyId)->get();
        }

        return $query->get();
    }

    /**
     * Upload each local zip to S3 under exports/rumah123/{date}/...
     *
     * @param  array<int, array{path:string, bytes:int, properties:int}>  $zips
     * @return array<int, array{s3_path:string, bytes:int, properties:int}>
     */
    protected function uploadZips(array $zips): array
    {
        $disk = media_disk('private');
        $datePrefix = 'exports/rumah123/'.now()->format('Y/m/d').'/'.Str::uuid()->toString();

        $out = [];
        foreach ($zips as $zip) {
            $remote = $datePrefix.'/'.basename($zip['path']);
            $stream = fopen($zip['path'], 'rb');
            $disk->writeStream($remote, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
            $out[] = [
                's3_path' => $remote,
                'bytes' => $zip['bytes'],
                'properties' => $zip['properties'],
            ];
        }

        return $out;
    }

    /**
     * @param  Collection<int,Property>  $properties
     */
    protected function issueTitle($properties): string
    {
        if ($this->propertyId !== null && $properties->count() === 1) {
            $title = $properties->first()->title ?? "Properti #{$this->propertyId}";

            return "Upload ke Rumah123: {$title}";
        }

        return "Upload {$properties->count()} properti ke Rumah123";
    }

    /**
     * @param  Collection<int,Property>  $properties
     * @param  array<int, array{filename:string,url:string,bytes:int,properties:int}>  $files
     */
    protected function issueBody($properties, array $files, \DateTimeInterface $expiresAt): string
    {
        return json_encode([
            'fixture' => true, 'property_ids' => $properties->pluck('id')->all(), 'files' => $files,
            'expires_at' => $expiresAt->format(DATE_ATOM),
        ], JSON_THROW_ON_ERROR);
    }

    protected function cleanup(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $file) {
            $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
        }
        @rmdir($dir);
    }
}
