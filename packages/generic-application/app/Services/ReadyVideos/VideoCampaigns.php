<?php

namespace App\Services\ReadyVideos;

use App\Jobs\SendReadyVideo;
use App\Models\BufferAccount;
use App\Models\Property;
use App\Models\ReadyVideo;
use App\Models\ReadyVideoCampaign;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class VideoCampaigns
{
    public function activate(ReadyVideoCampaign $campaign): void
    {
        DB::transaction(function () use ($campaign): void {
            $campaign = ReadyVideoCampaign::lockForUpdate()->findOrFail($campaign->id);
            if (! in_array($campaign->status, ['draft', 'paused', 'held'], true)) {
                throw new \DomainException('Hanya draft, paused atau held dapat diaktifkan.');
            }
            Validator::make($campaign->toArray(), [
                'caption' => 'required|string|max:10000', 'targets' => 'required|array|min:1|max:30',
                'targets.*.buffer_account_id' => 'required|integer', 'targets.*.channel_id' => 'required|string|max:255|distinct',
                'starts_at' => 'required|date', 'expires_at' => 'nullable|date|after:starts_at',
                'recurrence' => 'required|in:once,daily,weekly,monthly', 'interval_days' => 'required|integer|min:1|max:365',
                'weekdays' => 'nullable|array', 'weekdays.*' => 'integer|min:1|max:7',
                'month_end' => 'required|in:skip,last', 'max_occurrences' => 'nullable|integer|min:1|max:1000',
            ])->validate();
            if ($campaign->recurrence === 'weekly' && empty($campaign->weekdays)) {
                throw new \DomainException('Pilih hari untuk jadwal mingguan.');
            }
            $eligibility = app(VideoEligibility::class);
            $eligibility->check($campaign, activation: true);
            $targets = [];
            foreach ($campaign->targets as $target) {
                $resolved = $eligibility->target($campaign, $target);
                $targets[] = array_merge($target, ['service' => strtolower($resolved['channel']['service']),
                    'resolved_caption' => $resolved['caption'], 'contact_snapshot' => $resolved['account']->whatsapp_number]);
            }
            if ($campaign->video->contains_contact && count(array_unique(array_column($targets, 'buffer_account_id'))) > 1) {
                throw new \DomainException('Video dengan nomor tertanam hanya boleh untuk satu akun. Unggah versi tanpa nomor untuk beberapa agen.');
            }
            $next = app(VideoSchedule::class)->next($campaign, now()->toImmutable());
            if (! $next) {
                throw new \DomainException('Tidak ada jadwal masa depan yang masih berlaku.');
            }
            // Use a direct update here only: the edit hook intentionally invalidates approvals.
            $campaign->targets = $targets;
            $campaign->status = 'draft';
            $campaign->save();
            $campaign->update(['status' => 'active', 'next_due_at' => $next,
                'activation_version' => (int) $campaign->activation_version + 1,
                'property_snapshot' => $eligibility->snapshot($campaign->video), 'reason' => null]);
            $campaign->audit('activated', ['next_due_at' => $next->toIso8601String(), 'targets' => $targets]);
        });
    }

    public function halt(ReadyVideoCampaign $campaign, string $status, string $reason): void
    {
        if (! in_array($status, ['paused', 'stopped', 'held', 'expired', 'completed'], true)) {
            throw new \InvalidArgumentException('Invalid campaign state.');
        }
        DB::transaction(function () use ($campaign, $status, $reason): void {
            $current = ReadyVideoCampaign::lockForUpdate()->findOrFail($campaign->id);
            if (in_array($current->status, ['stopped', 'expired', 'completed'], true)
                || ($status === 'paused' && $current->status !== 'active')) {
                return;
            }
            $current->update(['status' => $status, 'next_due_at' => null, 'reason' => $reason]);
            $current->deliveries()->where('status', 'scheduled')->update(['status' => 'held', 'reason' => $reason]);
            $current->audit($status, ['reason' => $reason]);
        });
    }

    public function invalidate(ReadyVideoCampaign $campaign, string $reason): void
    {
        DB::transaction(function () use ($campaign, $reason): void {
            $current = ReadyVideoCampaign::lockForUpdate()->findOrFail($campaign->id);
            if ($current->status !== 'active') {
                return;
            }
            $terminal = $current->expires_at && now()->gte($current->expires_at);
            $terminal = $terminal || Property::whereKey($current->video?->property_ids ?? [])->whereIn('status', ['Sold', 'Cancel'])->exists();
            $this->halt($current, $terminal ? 'expired' : 'held', $reason);
        });
    }

    public function tick(): int
    {
        $count = 0;
        ReadyVideoCampaign::where('status', 'active')
            ->where(fn ($q) => $q->where('next_due_at', '<=', now())->orWhere('expires_at', '<=', now()))
            ->orderBy('id')->limit(100)->pluck('id')->each(function ($id) use (&$count): void {
                DB::transaction(function () use ($id, &$count): void {
                    $campaign = ReadyVideoCampaign::lockForUpdate()->find($id);
                    if (! $campaign || $campaign->status !== 'active') {
                        return;
                    }
                    try {
                        app(VideoEligibility::class)->check($campaign);
                    } catch (\Throwable $e) {
                        $this->invalidate($campaign, $e->getMessage());

                        return;
                    }
                    $due = $campaign->next_due_at;
                    if (! $due || $due->isFuture()) {
                        return;
                    }
                    $missed = $due->lt(now()->subMinutes(5));
                    foreach ($campaign->targets as $target) {
                        $delivery = $campaign->deliveries()->firstOrCreate([
                            'due_at' => $due, 'channel_id' => $target['channel_id'],
                        ], [
                            'buffer_account_id' => BufferAccount::whereKey($target['buffer_account_id'])->exists() ? $target['buffer_account_id'] : null,
                            'channel_service' => $target['service'],
                            'occurrence_key' => $campaign->id.':'.$due->format('YmdHis'),
                            'activation_version' => $campaign->activation_version,
                            'caption' => $this->captionForDelivery($campaign, $target),
                            'media_sha256' => $campaign->video->sha256, 'property_ids' => $campaign->video->property_ids ?? [],
                            'status' => $missed ? 'missed' : 'scheduled',
                            'reason' => $missed ? 'Jadwal terlewat lebih dari 5 menit; tidak diputar ulang.' : null,
                        ]);
                        if ($delivery->wasRecentlyCreated && ! $missed) {
                            SendReadyVideo::dispatch($delivery->id)->afterCommit();
                            $count++;
                        }
                    }
                    $next = app(VideoSchedule::class)->next($campaign, now()->toImmutable()->max($due));
                    $campaign->update(['next_due_at' => $next]);
                    if (! $next) {
                        // Completion refers to planning only; delivery jobs must still be allowed to finish.
                        $campaign->update(['reason' => 'Seluruh jadwal sudah dibuat; menunggu hasil pengiriman.']);
                    }
                });
            });

        return $count;
    }

    private function captionForDelivery(ReadyVideoCampaign $campaign, array $target): string
    {
        return $target['resolved_caption'] ?? $campaign->caption;
    }

    public function propertyChanged(Property $property): void
    {
        if (! $property->trashed() && (! $property->wasChanged('status') || ! in_array($property->status, ['Sold', 'Cancel', 'Draft', 'Expired'], true))) {
            return;
        }
        $ids = ReadyVideo::whereJsonContains('property_ids', (int) $property->id)->pluck('id');
        ReadyVideoCampaign::whereIn('ready_video_id', $ids)->where('status', 'active')->get()
            ->each(fn ($c) => $this->invalidate($c, 'Status properti #'.$property->id.' berubah menjadi '.$property->status.'.'));
    }
}
