<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Properties\PropertyResource;
use App\Jobs\SyncPropertiesToRumahpost;
use App\Models\Property;
use App\Models\RumahpostConnection;
use App\Services\Rumahpost\RumahpostConfig;
use App\Services\Rumahpost\RumahpostConnectionManager;
use App\Services\Rumahpost\RumahpostRanking;
use App\Services\Rumahpost\RumahpostSyncSet;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * Per-user RumahPost integration settings.
 *
 * Slug is /dashboard/rumahpost. The OAuth callback redirects back here via
 * `filament.dashboard.pages.rumahpost`.
 */
class RumahpostIntegration extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-path-rounded-square';

    protected static ?string $navigationLabel = 'Sinkronisasi RumahPost';

    protected static ?string $title = 'Sinkronisasi RumahPost';

    protected static ?string $slug = 'rumahpost';

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.pages.rumahpost-integration';

    /**
     * The eligible set is not user-scoped, so anyone who can view properties can
     * sync them. Same role list as PropertyResource::canViewAny().
     */
    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, ['Admin', 'Property Lister', 'Social Media Manager', 'Promotor'], true);
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Properti';
    }

    public function mount(): void
    {
        if (session('success')) {
            Notification::make()->title(session('success'))->success()->send();
        }
        if (session('error')) {
            Notification::make()->title(session('error'))->danger()->send();
        }
    }

    public function getConnectionProperty(): ?RumahpostConnection
    {
        return RumahpostConnection::query()->where('user_id', auth()->id())->first();
    }

    public function getIsConfiguredProperty(): bool
    {
        return RumahpostConfig::enabled();
    }

    public function getConnectUrlProperty(): string
    {
        return route('oauth.rumahpost.redirect');
    }

    /**
     * The snapshot a full sync would send right now — the ranked payload, the
     * locally rejected properties, and how many the 500 cap would drop.
     *
     * Memoised because the view reads it several times and building it walks
     * every Published property.
     *
     * @return array{properties: array<int, array<string, mixed>>, rejected: array<int, array<string, string>>, truncated: int, eligible: int}
     */
    public function getSyncSnapshotProperty(): array
    {
        return $this->snapshotCache ??= app(RumahpostSyncSet::class)->full();
    }

    /**
     * Deliberately not named `$syncSnapshot`: a real property with the computed
     * property's name shadows it for callers inside this class, and the null
     * would be silent.
     *
     * @var array<string, mixed>|null
     */
    protected ?array $snapshotCache = null;

    /**
     * Ranked rows for display, each carrying whether it sits inside the plan
     * quota and why it ranks where it does.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getRankedRowsProperty(): array
    {
        $quota = $this->getConnectionProperty()?->quota() ?? 0;
        $properties = $this->getSyncSnapshotProperty()['properties'];

        // Enough to show the whole selection plus the listings next in line, so
        // the user can see what a plan upgrade would pull in.
        $titles = Property::query()
            ->whereIn('id', array_map(static fn (array $row) => (int) $row['sourcePropertyId'], array_slice($properties, 0, 50)))
            ->pluck('title', 'id');

        $rows = [];

        foreach (array_slice($properties, 0, 50) as $index => $row) {
            $rows[] = [
                'rank' => $index + 1,
                'id' => $row['sourcePropertyId'],
                'title' => $titles[(int) $row['sourcePropertyId']] ?? '(tanpa judul)',
                'reason' => RumahpostRanking::reason($row),
                'withinQuota' => $index < $quota,
            ];
        }

        return $rows;
    }

    /**
     * Rejected properties, each resolved to a title and a link to go fix it.
     *
     * The stored list only holds ids and reasons, which tells the user what is
     * wrong but not which listing — and the whole point of surfacing rejections
     * is that someone can act on them.
     *
     * The link goes to the edit page when the user may edit that record and to
     * the view page otherwise: PropertyResource::canEdit() scopes a Promotor to
     * their own listings, so an edit link on someone else's would only 403.
     * Viewing is still enough to see what is missing.
     *
     * @return array<int, array{id: string, title: ?string, reason: string, url: ?string, trashed: bool}>
     */
    public function getRejectedRowsProperty(): array
    {
        $connection = $this->getConnectionProperty();

        $rejected = $connection?->last_rejected ?: $this->getSyncSnapshotProperty()['rejected'];

        if ($rejected === []) {
            return [];
        }

        $ids = array_map(static fn (array $row) => (int) ($row['sourcePropertyId'] ?? 0), $rejected);

        // withTrashed so a property soft-deleted after the sync still resolves to
        // a title rather than silently becoming an anonymous id.
        $properties = Property::query()->withTrashed()->whereIn('id', $ids)->get()->keyBy('id');

        $rows = [];

        foreach ($rejected as $row) {
            $id = (string) ($row['sourcePropertyId'] ?? '');
            $property = $properties[(int) $id] ?? null;

            $rows[] = [
                'id' => $id,
                'title' => $property?->title,
                'reason' => (string) ($row['reason'] ?? ''),
                // A property deleted since the sync has no page worth linking to.
                'url' => $property === null ? null : $this->propertyUrl($property),
                // Soft-deleted properties drop out of the eligible set, so one
                // still listed here is a leftover from a sync that ran before
                // the deletion. Saying so beats the user wondering why it is
                // being reported at all.
                'trashed' => (bool) $property?->trashed(),
            ];
        }

        return $rows;
    }

    private function propertyUrl(Property $property): ?string
    {
        if (PropertyResource::canEdit($property)) {
            return PropertyResource::getUrl('edit', ['record' => $property]);
        }

        if (PropertyResource::canView($property)) {
            return PropertyResource::getUrl('view', ['record' => $property]);
        }

        return null;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('connect')
                ->label('Hubungkan akun RumahPost')
                ->icon('heroicon-o-link')
                ->color('primary')
                ->url(fn (): string => $this->getConnectUrlProperty())
                ->visible(fn (): bool => $this->getIsConfiguredProperty() && $this->getConnectionProperty() === null),

            Action::make('resync')
                ->label('Sinkronkan ulang')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Sinkronkan ulang seluruh properti eligible')
                ->modalDescription('Mengirim ulang seluruh himpunan eligible ke RumahPost. Iklan yang tidak ada di kiriman ini akan diarsipkan di RumahPost — riwayat postingnya tetap utuh.')
                ->modalSubmitActionLabel('Sinkronkan')
                ->visible(fn (): bool => $this->getConnectionProperty() !== null)
                ->action(function (): void {
                    SyncPropertiesToRumahpost::dispatch($this->getConnectionProperty()->id, 'full');

                    Notification::make()
                        ->title('Sinkronisasi diantrekan')
                        ->body('Hasilnya muncul di halaman ini setelah selesai diproses.')
                        ->success()
                        ->send();
                }),

            Action::make('disconnect')
                ->label('Putuskan koneksi')
                ->icon('heroicon-o-x-mark')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('Putuskan koneksi RumahPost')
                ->modalDescription('Token dicabut dan seluruh iklan hasil sinkronisasi diarsipkan di RumahPost. Iklan tidak dihapus, jadi riwayat postingnya tetap tersimpan.')
                ->modalSubmitActionLabel('Putuskan')
                ->visible(fn (): bool => $this->getConnectionProperty() !== null)
                ->action(function (RumahpostConnectionManager $manager): void {
                    $manager->disconnect($this->getConnectionProperty());

                    Notification::make()
                        ->title('Koneksi RumahPost diputuskan')
                        ->success()
                        ->send();
                }),
        ];
    }
}
