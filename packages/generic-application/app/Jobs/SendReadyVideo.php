<?php

namespace App\Jobs;

use App\Exceptions\BufferQuotaPaused;
use App\Models\ReadyVideoDelivery;
use App\Services\BufferRateLimit;
use App\BuildSafe\FixtureBufferTransport as BufferService;
use App\Services\ReadyVideos\VideoBudget;
use App\Services\ReadyVideos\VideoCampaigns;
use App\Services\ReadyVideos\VideoEligibility;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;

class SendReadyVideo implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // Middleware may release before any write. Once claimed, handle() never submits again.
    public int $tries = 25;

    public int $timeout = 150;

    public function __construct(public int $deliveryId) {}

    public function middleware(): array
    {
        $row = ReadyVideoDelivery::find($this->deliveryId);

        return $row ? [
            (new WithoutOverlapping('buffer-property-account:'.$row->buffer_account_id))->shared()->releaseAfter(15)->expireAfter(660),
            (new WithoutOverlapping('buffer-ready-channel:'.$row->channel_id))->shared()->releaseAfter(15)->expireAfter(660),
        ] : [];
    }

    public function handle(VideoEligibility $eligibility, BufferService $buffer, VideoBudget $budget): void
    {
        if (! ReadyVideoDelivery::whereKey($this->deliveryId)->where('status', 'scheduled')
            ->update(['status' => 'processing', 'started_at' => now()])) {
            return;
        }
        $row = ReadyVideoDelivery::with(['campaign.video', 'account'])->findOrFail($this->deliveryId);
        $sent = false;
        try {
            $campaign = $row->campaign;
            if ((int) $campaign->activation_version !== (int) $row->activation_version) {
                throw new \DomainException('Versi aktivasi berubah; pengiriman lama tidak boleh diputar ulang.');
            }
            try {
                $eligibility->check($campaign);
            } catch (\Throwable $e) {
                app(VideoCampaigns::class)->invalidate($campaign, $e->getMessage());
                throw $e;
            }
            if ($row->due_at->isFuture() || $row->due_at->lt(now()->subMinutes(5))) {
                throw new \DomainException('Di luar jendela jadwal; tidak ada replay.');
            }
            $target = collect($campaign->targets)->firstWhere('channel_id', $row->channel_id);
            if (! $target || (int) $target['buffer_account_id'] !== (int) $row->buffer_account_id) {
                throw new \DomainException('Target telah diubah.');
            }
            if (ReadyVideoDelivery::where('channel_id', $row->channel_id)->whereKeyNot($row->id)
                ->whereIn('status', ['submitting', 'uncertain'])->exists()) {
                throw new \DomainException('Pengiriman channel sebelumnya belum pasti; perlu rekonsiliasi.');
            }
            $resolved = $eligibility->target($campaign, $target);
            $account = $resolved['account'];
            if ($resolved['caption'] !== $row->caption || strtolower($resolved['channel']['service']) !== $row->channel_service
                || $campaign->video->sha256 !== $row->media_sha256
                || ($campaign->video->contains_contact && $account->whatsapp_number !== ($target['contact_snapshot'] ?? null))) {
                throw new \DomainException('Konten/nomor akun berubah sejak jadwal disiapkan.');
            }
            if (app(BufferRateLimit::class)->blockedState($account)) {
                throw new BufferQuotaPaused(app(BufferRateLimit::class)->description($account));
            }
            if (ReadyVideoDelivery::where('channel_id', $row->channel_id)->whereKeyNot($row->id)
                ->where('media_sha256', $row->media_sha256)->whereIn('status', ['accepted', 'published'])
                ->whereBetween('due_at', [$row->due_at->subHour(), $row->due_at->addHour()])->exists()) {
                throw new \DomainException('Video identik sudah dikirim ke channel ini dalam satu jam.');
            }
            $budget->assertAvailable($account, $row->property_ids ?? [], $row->occurrence_key);
            // Persistent checkpoint precedes the external request; a killed worker cannot resend.
            $row->update(['status' => 'submitting']);
            $campaign->refresh();
            $eligibility->check($campaign);
            if ((int) $campaign->activation_version !== (int) $row->activation_version) {
                throw new \DomainException('Kampanye diaktifkan ulang saat worker berjalan; pengiriman lama ditahan.');
            }
            $sent = true;
            $id = $buffer->createReadyVideoPost($account, $row->channel_id, $row->caption,
                media_url($campaign->video->storage_key), $row->channel_service,
                $campaign->video->thumbnail_key ? media_url($campaign->video->thumbnail_key) : null);
            $row->update(['status' => 'accepted', 'buffer_post_id' => $id, 'accepted_at' => now(), 'reason' => null]);
        } catch (\Throwable $e) {
            $row->update(['status' => $sent && ! $e instanceof BufferQuotaPaused ? 'uncertain' : 'held',
                'reason' => mb_substr($e->getMessage(), 0, 1500)]);
        }
    }

    public function failed(?\Throwable $e): void
    {
        $row = ReadyVideoDelivery::find($this->deliveryId);
        if ($row && in_array($row->status, ['scheduled', 'processing', 'submitting'], true)) {
            $row->update(['status' => $row->status === 'submitting' ? 'uncertain' : 'held',
                'reason' => 'Worker terhenti. Tidak ada pengiriman ulang otomatis; periksa hasil terlebih dahulu.']);
        }
    }
}
