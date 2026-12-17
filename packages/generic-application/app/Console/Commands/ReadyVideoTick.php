<?php

namespace App\Console\Commands;

use App\Models\BufferAccount;
use App\Models\ReadyVideoCampaign;
use App\Models\ReadyVideoDelivery;
use App\Services\BufferRateLimit;
use App\BuildSafe\FixtureBufferTransport as BufferService;
use App\Services\ReadyVideos\VideoCampaigns;
use Illuminate\Console\Command;

class ReadyVideoTick extends Command
{
    protected $signature = 'buffer:ready-videos';

    protected $description = 'Dispatch due ready-video campaigns; reconcile bounded known Buffer post IDs without replay.';

    public function handle(VideoCampaigns $campaigns, BufferService $buffer): int
    {
        ReadyVideoDelivery::whereIn('status', ['processing', 'submitting'])->where('started_at', '<', now()->subMinutes(15))
            ->get()->each(fn ($row) => $row->update(['status' => $row->status === 'submitting' ? 'uncertain' : 'held',
                'reason' => 'Worker terhenti; tidak ada resend otomatis.']));
        $this->info('Dispatched: '.$campaigns->tick());
        $rows = ReadyVideoDelivery::whereIn('status', ['accepted', 'uncertain'])->whereNotNull('buffer_post_id')
            ->where(fn ($q) => $q->whereNull('last_checked_at')
                ->orWhere(fn ($q) => $q->where('created_at', '>', now()->subHours(2))->where('last_checked_at', '<', now()->subMinutes(15)))
                ->orWhere(fn ($q) => $q->whereBetween('created_at', [now()->subDay(), now()->subHours(2)])->where('last_checked_at', '<', now()->subHours(2)))
                ->orWhere(fn ($q) => $q->where('created_at', '<=', now()->subDay())->where('last_checked_at', '<', now()->subDay())))
            ->orderBy('last_checked_at')->limit(100)->get();
        foreach ($rows->groupBy('buffer_account_id') as $accountId => $deliveries) {
            $account = BufferAccount::find($accountId);
            if (! $account || app(BufferRateLimit::class)->blockedState($account)) {
                continue;
            }
            ReadyVideoDelivery::whereKey($deliveries->modelKeys())->update(['last_checked_at' => now()]);
            try {
                $posts = $buffer->getPosts($account, $deliveries->pluck('buffer_post_id')->all());
                foreach ($deliveries as $row) {
                    $post = $posts[$row->buffer_post_id] ?? [];
                    if (($post['channelId'] ?? null) !== $row->channel_id) {
                        $row->update(['status' => 'uncertain', 'reason' => 'Identitas channel pada readback tidak cocok; perlu pemeriksaan.']);

                        continue;
                    }
                    if (($post['status'] ?? '') === 'sent') {
                        $row->update(['status' => 'published', 'published_at' => $post['sentAt'] ?? now(),
                            'external_url' => $post['externalLink'] ?? null, 'reason' => null]);
                    } elseif (in_array($post['status'] ?? '', ['error', 'failed'], true)) {
                        $row->update(['status' => 'uncertain', 'reason' => 'Buffer melaporkan error; pastikan di platform sebelum melepas hold.']);
                    }
                }
            } catch (\Throwable $e) {
                $this->warn('Rekonsiliasi tertunda untuk akun #'.$accountId.'; tidak ada resend.');
            }
        }
        ReadyVideoCampaign::where('status', 'active')->whereNull('next_due_at')
            ->whereDoesntHave('deliveries', fn ($q) => $q->whereIn('status', ['scheduled', 'processing', 'submitting', 'accepted', 'uncertain']))
            ->limit(100)->get()->each(fn ($c) => $c->update(['status' => 'completed']));

        return self::SUCCESS;
    }
}
