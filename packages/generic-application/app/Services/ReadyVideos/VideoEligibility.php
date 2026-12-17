<?php

namespace App\Services\ReadyVideos;

use App\Models\BufferAccount;
use App\Models\Property;
use App\Models\ReadyVideo;
use App\Models\ReadyVideoCampaign;
use App\BuildSafe\FixtureBufferTransport as BufferService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class VideoEligibility
{
    public function regularAccount(BufferAccount $account): bool
    {
        return $account->is_active && ! $account->isSeratusArt() && ! $account->promote_loker_gianyar
            && ! $account->promote_lelang && ! $account->promote_sosmed_kos && ! $account->promote_master_cpns
            && ! $account->promote_jasa_drone;
    }

    public function channels(BufferAccount $account, bool $refresh = false): array
    {
        $key = 'ready-video-channels:'.$account->id;
        if ($refresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, 300, fn () => app(BufferService::class)->readyVideoChannels($account));
    }

    public function automaticChannel(array $channel): bool
    {
        $service = strtolower((string) ($channel['service'] ?? ''));

        return filled($channel['id'] ?? null) && ! ($channel['isDisconnected'] ?? true)
            && in_array($service, ['facebook', 'instagram', 'youtube', 'tiktok', 'threads', 'twitter', 'x', 'linkedin', 'bluesky'], true)
            && ! ($service === 'instagram' && ($channel['type'] ?? '') === 'profile')
            && ! ($service === 'facebook' && ($channel['type'] ?? '') === 'group');
    }

    /** Form selection only: preserve existing rows/captions; never activate or submit. */
    public function allTargets(array $existing = []): array
    {
        $targets = array_filter($existing, fn ($target) => filled($target['buffer_account_id'] ?? null)
            || filled($target['channel_id'] ?? null) || filled($target['caption'] ?? null));
        $selected = array_fill_keys(array_filter(array_column($targets, 'channel_id')), true);
        foreach (BufferAccount::active()->orderBy('id')->get() as $account) {
            if (! $this->regularAccount($account) || (int) $account->posts_per_day < 1 || $account->getSelectedChannelIds() === []) {
                continue;
            }
            foreach ($this->channels($account) as $channel) {
                $id = (string) ($channel['id'] ?? '');
                if (! $this->automaticChannel($channel) || ! in_array($id, $account->getSelectedChannelIds(), true) || isset($selected[$id])) {
                    continue;
                }
                $targets[(string) Str::uuid()] = ['buffer_account_id' => $account->id, 'channel_id' => $id, 'caption' => null];
                $selected[$id] = true;
            }
        }
        if (count($targets) > 30) {
            throw new \DomainException('Maksimal 30 tujuan per kampanye. Pilih tujuan secara manual atau pisahkan kampanye; pilihan lama tidak diubah.');
        }

        return $targets;
    }

    public function properties(ReadyVideo $video): Collection
    {
        $ids = array_values(array_unique(array_map('intval', $video->property_ids ?? [])));
        if (! in_array($video->scope, ['single', 'multiple', 'global'], true)
            || ($video->scope === 'single' && count($ids) !== 1)
            || ($video->scope === 'multiple' && count($ids) < 2)
            || ($video->scope === 'global' && count($ids) !== 0) || count($ids) > 100) {
            throw new \DomainException('Pilih satu, beberapa (maksimal 100), atau tanpa properti sesuai isi video.');
        }
        $properties = Property::whereKey($ids)->get();
        if ($properties->count() !== count($ids) || $properties->contains(fn ($p) => $p->status !== 'Published')) {
            throw new \DomainException('Properti hilang atau tidak Published; video ditahan.');
        }
        if ($video->contains_price && $properties->contains(fn ($p) => $p->hide_price)) {
            throw new \DomainException('Video memuat harga tetapi harga properti disembunyikan.');
        }

        return $properties;
    }

    public function snapshot(ReadyVideo $video): array
    {
        return $this->properties($video)->mapWithKeys(fn ($p) => [$p->id => $this->fingerprint($p)])->all();
    }

    private function fingerprint(Property $property): string
    {
        return hash('sha256', json_encode($property->only(['title', 'slug', 'type', 'status', 'harga_jual', 'harga_per', 'hide_price',
            'location_id', 'luas_tanah', 'luas_bangunan', 'jumlah_kamar', 'jumlah_kamar_mandi', 'jumlah_lantai',
            'carport', 'daya_listrik', 'hadap_ke', 'akses_jalan', 'shm_not_provided'])));
    }

    public function check(ReadyVideoCampaign $campaign, bool $activation = false): void
    {
        $video = $campaign->video;
        if (! $video || $video->status !== 'ready' || ! $video->sha256) {
            throw new \DomainException('Video belum selesai divalidasi.');
        }
        if ($campaign->expires_at && now()->gte($campaign->expires_at)) {
            throw new \DomainException('Kampanye kedaluwarsa.');
        }
        if (! $activation && $campaign->status !== 'active') {
            throw new \DomainException('Kampanye tidak aktif.');
        }
        $snapshot = $this->snapshot($video);
        if (! $activation && $snapshot !== ($campaign->property_snapshot ?? [])) {
            throw new \DomainException('Informasi properti berubah; periksa ulang video dan aktifkan kembali.');
        }
        if ($video->scope === 'global' && $campaign->recurrence !== 'once' && ! $campaign->expires_at) {
            throw new \DomainException('Video global berulang wajib memiliki tanggal kedaluwarsa.');
        }
        if (! media_disk()->exists($video->storage_key)) {
            throw new \DomainException('Original video tidak ditemukan.');
        }
    }

    public function caption(ReadyVideoCampaign $campaign, BufferAccount $account, array $target): string
    {
        $properties = $this->properties($campaign->video);
        $template = (string) (($target['caption'] ?? null) ?: $campaign->caption);
        $text = strtr($template, [
            '{whatsapp}' => (string) $account->whatsapp_number,
            '{property_url}' => $properties->count() === 1 ? url('/properties/'.$properties->first()->slug) : '',
        ]);
        if (preg_match('/\{[^{}]+\}/', $text)
            || (str_contains($template, '{whatsapp}') && blank($account->whatsapp_number))
            || (str_contains($template, '{property_url}') && $properties->count() !== 1)) {
            throw new \DomainException('Placeholder caption belum lengkap.');
        }

        return $text;
    }

    public function target(ReadyVideoCampaign $campaign, array $target): array
    {
        $account = BufferAccount::find($target['buffer_account_id'] ?? null);
        if (! $account || ! $this->regularAccount($account)) {
            throw new \DomainException('Akun tidak aktif atau memakai sumber konten khusus.');
        }
        if ((int) $account->posts_per_day < 1) {
            throw new \DomainException('Akun tidak memiliki jatah posting harian.');
        }
        $id = (string) ($target['channel_id'] ?? '');
        if (! in_array($id, $account->getSelectedChannelIds(), true)) {
            throw new \DomainException('Channel tidak lagi dipilih pada akun Buffer.');
        }
        $channel = collect($this->channels($account))->firstWhere('id', $id);
        $service = strtolower((string) ($channel['service'] ?? ''));
        if (! $channel || ! $this->automaticChannel($channel)) {
            throw new \DomainException('Channel terputus, tidak didukung, atau hanya mendukung posting manual.');
        }
        if ($campaign->video->contains_price && $account->hide_price) {
            throw new \DomainException('Akun menyembunyikan harga; gunakan versi video tanpa harga.');
        }
        $info = $campaign->video->media_info;
        $max = in_array($service, ['twitter', 'x'], true) ? 140 : (in_array($service, ['youtube', 'instagram'], true) ? 180 : 900);
        if (($info['duration'] ?? 0) > $max
            || (in_array($service, ['facebook', 'youtube', 'instagram', 'tiktok'], true) && ($info['width'] ?? 0) > ($info['height'] ?? 0))) {
            throw new \DomainException('Durasi atau orientasi video tidak sesuai channel; unggah versi yang kompatibel.');
        }
        $caption = $this->caption($campaign, $account, $target);
        app(BufferService::class)->validateReadyVideoCaption($caption, $service);

        return ['account' => $account, 'channel' => $channel, 'caption' => $caption];
    }
}
