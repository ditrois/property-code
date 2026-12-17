<?php

namespace App\Services;

use App\Models\BufferAccount;
use App\Models\Property;
use App\Models\SocialMedia;
use App\Models\SocialMediaPost;
use Illuminate\Support\Facades\Log;

/**
 * After Buffer successfully creates a post on N channels, mirror the result
 * into a SocialMediaPost row so the Social Media Manager dashboard reflects
 * what was published.
 *
 * The mirror:
 *   - Sets created_by to the BufferAccount's related user_id (the social
 *     media manager responsible for the account, not the admin who clicked
 *     "Tes 2").
 *   - Looks up each successful channel's SocialMedia row by matching Buffer's
 *     service name (e.g. "instagram") against SocialMedia.name (case-
 *     insensitive). Channels with no SocialMedia counterpart in our DB are
 *     skipped silently.
 *   - Stores each channel as a `social_media_links` entry with the Buffer
 *     post URL (https://publish.buffer.com/posts/{id}) — operators can later
 *     update the link to the actual social-platform URL once Buffer publishes.
 */
class SocialMediaPostMirror
{
    /**
     * @param  array<int, array{channelId: string, postId: ?string, error: ?string}>  $results
     *         Per-channel results from BufferService::createPostBatch().
     * @param  array<string, string>  $serviceByChannel
     *         channelId => service name map (also from BufferService).
     */
    public function mirror(
        Property $property,
        BufferAccount $account,
        array $results,
        array $serviceByChannel,
    ): ?SocialMediaPost {
        if (! $account->user_id) {
            Log::info('SocialMediaPostMirror: BufferAccount has no user_id, skipping mirror', [
                'buffer_account_id' => $account->id,
            ]);
            return null;
        }

        $links = [];
        foreach ($results as $r) {
            if (empty($r['postId'])) {
                continue; // failed channels don't get a row
            }
            $service = $serviceByChannel[$r['channelId']] ?? null;
            if (! $service) {
                continue;
            }
            $socialMedia = $this->resolveSocialMediaByService($service);
            if (! $socialMedia) {
                Log::info('SocialMediaPostMirror: no SocialMedia row matches service', [
                    'service' => $service,
                ]);
                continue;
            }
            $links[] = [
                'social_media_id' => (string) $socialMedia->id,
                // Buffer's public post URL — operators can swap in the actual
                // platform URL after the publication settles.
                'link' => 'https://publish.buffer.com/posts/' . $r['postId'],
            ];
        }

        if (empty($links)) {
            Log::info('SocialMediaPostMirror: no successful channels with a SocialMedia match', [
                'buffer_account_id' => $account->id,
                'property_id' => $property->id,
            ]);
            return null;
        }

        $post = SocialMediaPost::create([
            'property_id' => $property->id,
            'created_by' => $account->user_id,
            'social_media_links' => $links,
        ]);

        Log::info('SocialMediaPostMirror: created SocialMediaPost', [
            'social_media_post_id' => $post->id,
            'buffer_account_id' => $account->id,
            'property_id' => $property->id,
            'channels' => count($links),
        ]);

        return $post;
    }

    /**
     * Resolve Buffer's service name to a SocialMedia row, biased toward the
     * "Reels / Shorts" variant for video-first platforms — since the mirrored
     * content IS a video reel, "FB Reels" is the right row, not "FB Marketplace".
     *
     * Each service maps to an ordered keyword list. The matcher tries:
     *   1. Exact name match for each keyword (lowercased) — operator's row
     *      name must equal the keyword exactly.
     *   2. Substring name match for each keyword.
     *   3. Icon match (`si-<service>`) — last-resort fallback for when names
     *      diverge entirely from the keyword list.
     *
     * Keyword order matters: "fb reels" comes before plain "facebook" so a
     * SocialMedia entry named "FB Reels" wins over a generic "Facebook"
     * row. Same for "youtube shorts" before "youtube".
     */
    private function resolveSocialMediaByService(string $service): ?SocialMedia
    {
        $service = mb_strtolower(trim($service));
        if ($service === '') {
            return null;
        }

        $keywords = match ($service) {
            'facebook' => ['fb reels', 'reels', 'facebook'],
            'instagram' => ['instagram'],
            'twitter', 'x' => ['x (twitter)', 'twitter', 'x'],
            'tiktok' => ['tiktok'],
            'threads' => ['threads'],
            'youtube' => ['youtube shorts', 'youtube'],
            'pinterest' => ['pinterest'],
            'linkedin' => ['linkedin'],
            'mastodon' => ['mastodon'],
            'bluesky' => ['bluesky'],
            default => [$service],
        };

        $all = SocialMedia::all();

        // 1. Exact name match
        foreach ($keywords as $kw) {
            foreach ($all as $sm) {
                if (mb_strtolower($sm->name) === $kw) {
                    return $sm;
                }
            }
        }
        // 2. Substring name match
        foreach ($keywords as $kw) {
            foreach ($all as $sm) {
                if (str_contains(mb_strtolower($sm->name), $kw)) {
                    return $sm;
                }
            }
        }
        // 3. Icon fallback (si-<service>) — useful when the operator renamed
        //    the row to something neither keyword nor service name matches.
        $iconKey = 'si-' . match ($service) {
            'twitter', 'x' => 'x',
            default => $service,
        };
        foreach ($all as $sm) {
            if (mb_strtolower((string) ($sm->icon ?? '')) === $iconKey) {
                return $sm;
            }
        }
        return null;
    }
}
