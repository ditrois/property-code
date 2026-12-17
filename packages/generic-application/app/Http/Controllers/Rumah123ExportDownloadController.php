<?php

namespace App\Http\Controllers;

use App\Models\Property;
use App\Services\Rumah123ExportBuilder;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class Rumah123ExportDownloadController extends Controller
{
    public function __invoke(Request $request, Property $property, Rumah123ExportBuilder $builder): StreamedResponse|RedirectResponse
    {
        abort_unless($request->user()?->role === 'Admin', 403);

        $property->refresh();
        abort_unless(
            $property->status === 'Published' && $property->posted_on_rumah123_at === null,
            404,
        );
        $property->loadMissing(['category', 'location.rumah123Area']);

        $workDir = storage_path('app/rumah123-direct-download-'.Str::uuid());

        if (! mkdir($workDir, 0700, true) && ! is_dir($workDir)) {
            abort(500);
        }

        $archiveHandle = null;

        try {
            $archives = $builder->build(collect([$property]), $workDir, persistResolvedArea: false);
            abort_unless(count($archives) === 1, 500);

            $archivePath = $archives[0]['path'] ?? null;
            $workDirRealPath = realpath($workDir);
            $archiveRealPath = is_string($archivePath) ? realpath($archivePath) : false;

            abort_unless(
                $workDirRealPath !== false
                    && $archiveRealPath !== false
                    && dirname($archiveRealPath) === $workDirRealPath,
                500,
            );

            clearstatcache(true, $archiveRealPath);
            $pathStatBefore = @lstat($archiveRealPath);
            abort_unless(
                is_array($pathStatBefore) && (($pathStatBefore['mode'] & 0170000) === 0100000),
                500,
            );

            $archiveHandle = @fopen($archiveRealPath, 'rb');
            abort_unless(is_resource($archiveHandle), 500);

            $openedStat = fstat($archiveHandle);
            clearstatcache(true, $archiveRealPath);
            $pathStatAfter = @lstat($archiveRealPath);
            abort_unless(
                is_array($openedStat)
                    && is_array($pathStatAfter)
                    && (($openedStat['mode'] & 0170000) === 0100000)
                    && (($pathStatAfter['mode'] & 0170000) === 0100000)
                    && $openedStat['dev'] === $pathStatBefore['dev']
                    && $openedStat['ino'] === $pathStatBefore['ino']
                    && $openedStat['dev'] === $pathStatAfter['dev']
                    && $openedStat['ino'] === $pathStatAfter['ino']
                    && $openedStat['size'] > 0,
                500,
            );
        } catch (Throwable $exception) {
            if (is_resource($archiveHandle)) {
                fclose($archiveHandle);
            }

            File::deleteDirectory($workDir);

            if ($exception instanceof ValidationException && ! $request->expectsJson()) {
                Notification::make()
                    ->title('Data Rumah123 belum lengkap')
                    ->body(collect($exception->errors())->flatten()->implode(' '))
                    ->danger()
                    ->send();

                return redirect()->route('filament.dashboard.resources.properties.view', ['record' => $property]);
            }

            throw $exception;
        }

        $filename = basename($archiveRealPath);
        $headers = [
            'Content-Type' => 'application/zip',
            'Content-Length' => (string) $openedStat['size'],
            'Cache-Control' => 'private, no-store',
        ];

        try {
            return response()->streamDownload(function () use ($archiveHandle, $workDir): void {
                try {
                    fpassthru($archiveHandle);
                } finally {
                    if (is_resource($archiveHandle)) {
                        fclose($archiveHandle);
                    }

                    File::deleteDirectory($workDir);
                }
            }, $filename, $headers, 'attachment');
        } catch (Throwable $exception) {
            if (is_resource($archiveHandle)) {
                fclose($archiveHandle);
            }

            File::deleteDirectory($workDir);

            throw $exception;
        }
    }
}
