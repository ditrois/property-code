<?php

namespace App\Services\Lelang;

use App\Exceptions\AuctionPostingNotApproved;
use App\Jobs\ReconcileAuctionSocialQueue;
use App\Models\Auction;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AuctionSocialApproval
{
    public function decide(Auction $auction, User $user, string $decision, string $fingerprint, ?string $reason = null): void
    {
        abort_unless($user->role === 'Admin', 403);
        abort_unless(in_array($decision, ['pending', 'approved', 'blocked'], true), 422);
        if ($decision === 'blocked' && trim((string) $reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Isi alasan pemblokiran.']);
        }
        $this->locked($auction->id, function () use ($auction, $user, $decision, $fingerprint, $reason) {
            DB::transaction(function () use ($auction, $user, $decision, $fingerprint, $reason) {
                $record = Auction::lockForUpdate()->findOrFail($auction->id);
                if (! hash_equals($record->socialApprovalFingerprint(), $fingerprint)) {
                    throw ValidationException::withMessages(['confirmation' => 'Data lot berubah. Muat ulang halaman dan periksa kembali sebelum memutuskan.']);
                }
                $record->forceFill([
                    'social_review_status' => $decision,
                    'social_reviewed_by' => $user->id,
                    'social_reviewed_at' => now(),
                    'social_review_reason' => $reason,
                    'social_review_fingerprint' => $decision === 'approved' ? $fingerprint : null,
                    'social_cleanup_status' => 'pending',
                    'social_cleanup_checked_at' => null,
                    'social_cleanup_error' => null,
                    'social_posting_enabled' => $decision === 'approved',
                    'social_posting_disabled_reason' => $decision === 'approved' ? null : 'Posting ditahan melalui verifikasi admin.',
                ]);
                $record->saveWithSocialApprovalLockHeld();
                $record->socialReviews()->create(['user_id' => $user->id, 'decision' => $decision, 'reason' => $reason, 'fingerprint' => $fingerprint]);
            });
        });
        // A sync queue must not try to reacquire the lock held by this decision.
        ReconcileAuctionSocialQueue::dispatch($auction->id)->afterCommit();
    }

    /** Serialize admin decisions with the final publish + ledger write, not with video rendering. */
    public function publish(int $auctionId, callable $send, ?string $fingerprint): mixed
    {
        return $this->locked($auctionId, function () use ($auctionId, $send, $fingerprint) {
            $auction = Auction::find($auctionId);
            if (! $auction || ! $auction->canBePostedToSocialMedia()
                || ! $fingerprint || ! hash_equals((string) $auction->social_review_fingerprint, $fingerprint)) {
                throw new AuctionPostingNotApproved('Lot atau materi posting belum mendapat persetujuan admin yang berlaku. Generate ulang setelah diverifikasi.');
            }

            return $send();
        });
    }

    public function locked(int $auctionId, callable $callback): mixed
    {
        try {
            return Cache::lock('auction-social-approval:'.$auctionId, 660)->block(5, $callback);
        } catch (LockTimeoutException $exception) {
            throw ValidationException::withMessages(['confirmation' => 'Lot sedang diproses. Coba kembali setelah proses selesai.']);
        }
    }
}
