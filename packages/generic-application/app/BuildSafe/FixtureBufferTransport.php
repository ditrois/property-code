<?php

declare(strict_types=1);

namespace App\BuildSafe;

use App\Models\BufferAccount;
use Closure;
use LogicException;
use RuntimeException;

/** Simulated remote objects, namespaced per synthetic account. Never opens a connection. */
final class FixtureBufferTransport
{
    public array $remote = [];

    public array $lookups = [];

    public array $deleteAttempts = [];

    public array $deleted = [];

    public array $nextLookupFailure = [];

    public array $nextDeleteFailure = [];

    public array $serviceLookups = [];

    public array $submissions = [];

    public ?Closure $beforeChannelServices = null;

    public ?Closure $duringSubmission = null;

    /** Optional per-channel failure for a single synthetic submission. */
    public array $failChannelsOnce = [];

    public bool $loseNextSubmissionResponse = false;

    public array $readyVideoWrites = [];

    public bool $loseNextReadyVideoResponse = false;

    public function readyVideoChannels(BufferAccount $account): array
    {
        $this->restrictReadyVideo($account);

        return [
            ['id' => 'fixture-ready-fb', 'service' => 'facebook', 'type' => 'page', 'isDisconnected' => false, 'displayName' => 'Synthetic FB'],
            ['id' => 'fixture-ready-ig', 'service' => 'instagram', 'type' => 'business', 'isDisconnected' => false, 'displayName' => 'Synthetic IG'],
        ];
    }

    public function validateReadyVideoCaption(string $caption, string $service): void
    {
        if (! str_starts_with($caption, 'Synthetic Ready Video ') || ! in_array($service, ['facebook', 'instagram'], true)) {
            throw new LogicException('Only the known fixture captions and services are accepted.');
        }
    }

    public function createReadyVideoPost(BufferAccount $account, string $channelId, string $caption, string $url, string $service, ?string $thumbnail = null): string
    {
        $this->restrictReadyVideo($account);
        $this->validateReadyVideoCaption($caption, $service);
        if (! in_array($channelId, ['fixture-ready-fb', 'fixture-ready-ig'], true)
            || ! str_starts_with($url, 'http://localhost/storage/ready-videos/originals/synthetic-') || $thumbnail !== null) {
            throw new LogicException('Only synthetic Ready Video media and destinations may reach this sender.');
        }
        $id = 'fixture-ready-post-'.(count($this->readyVideoWrites) + 1);
        $this->readyVideoWrites[] = ['account' => $account->id, 'channel' => $channelId, 'id' => $id];
        $this->remote[$account->id][$id] = ['id' => $id, 'status' => 'pending', 'channelId' => $channelId];
        if ($this->loseNextReadyVideoResponse) {
            $this->loseNextReadyVideoResponse = false;

            throw new RuntimeException('Synthetic lost Ready Video acknowledgement.');
        }

        return $id;
    }

    public function resolveChannelServices(BufferAccount $account): array
    {
        $this->restrict($account);
        $this->serviceLookups[] = $account->id;
        if ($this->beforeChannelServices !== null) {
            $callback = $this->beforeChannelServices;
            $this->beforeChannelServices = null;
            $callback();
        }

        return array_fill_keys($account->getSelectedChannelIds(), 'instagram');
    }

    public function createPostBatch(BufferAccount $account, array $posts, bool $manualAuctionTest = false): array
    {
        $this->restrict($account);
        foreach ($posts as $post) {
            if (! str_starts_with($post['text'] ?? '', 'Synthetic Publish ')
                || ! str_starts_with($post['videoUrl'] ?? '', 'http://localhost/storage/fixture-publish/')
                || ! in_array($post['channelId'] ?? null, $account->getSelectedChannelIds(), true)) {
                throw new LogicException('Only synthetic media, text and channels may reach the fixture sender.');
            }
        }
        if ($this->duringSubmission !== null) {
            ($this->duringSubmission)();
        }
        $this->submissions[] = ['account' => $account->id, 'posts' => $posts];
        if ($this->loseNextSubmissionResponse) {
            $this->loseNextSubmissionResponse = false;

            throw new RuntimeException('Synthetic lost response after submission.');
        }
        $batch = count($this->submissions);

        $failures = $this->failChannelsOnce;
        $this->failChannelsOnce = [];

        return array_map(static function (array $post, int $i) use ($batch, $failures, $manualAuctionTest): array {
            $failed = in_array($post['channelId'], $failures, true);

            return ['channelId' => $post['channelId'], 'postId' => $failed ? null : "fixture-post-{$batch}-{$i}",
                'error' => $failed ? 'Synthetic per-channel submission failure.' : null,
                ...($failed && $manualAuctionTest ? ['confirmedFailure' => true] : [])];
        }, $posts, array_keys($posts));
    }

    public function getPost(BufferAccount $account, string $postId): array
    {
        return $this->getPosts($account, [$postId])[$postId];
    }

    public function getPosts(BufferAccount $account, array $postIds): array
    {
        $this->restrict($account);
        $this->lookups[] = [$account->id, $postIds];
        if (isset($this->nextLookupFailure[$account->id])) {
            $error = $this->nextLookupFailure[$account->id];
            unset($this->nextLookupFailure[$account->id]);

            throw new RuntimeException($error);
        }

        $result = [];
        foreach ($postIds as $postId) {
            if (! isset($this->remote[$account->id][$postId])) {
                throw new RuntimeException('Post not found for id: '.$postId);
            }
            $result[$postId] = $this->remote[$account->id][$postId];
        }

        return $result;
    }

    public function deletePost(BufferAccount $account, string $postId): void
    {
        $this->restrict($account);
        $this->deleteAttempts[] = [$account->id, $postId];
        $record = $this->remote[$account->id][$postId] ?? null;
        if (! $record || ! in_array($record['status'], ['scheduled', 'draft', 'pending', 'notSent', 'queued'], true)
            || ! in_array('deletePost', $record['allowedActions'], true)) {
            throw new LogicException('Fixture received a cancellation attempt for an ineligible post.');
        }
        $failure = $this->nextDeleteFailure[$account->id][$postId] ?? null;
        unset($this->nextDeleteFailure[$account->id][$postId]);
        if ($failure === 'before') {
            throw new RuntimeException('Fixture transient error before cancellation.');
        }
        unset($this->remote[$account->id][$postId]);
        $this->deleted[] = [$account->id, $postId];
        if ($failure === 'after') {
            throw new RuntimeException('Fixture response lost after cancellation.');
        }
    }

    private function restrict(BufferAccount $account): void
    {
        $db = $account->getConnection();
        if (! app()->environment('testing') || $db->getDriverName() !== 'sqlite' || $db->getDatabaseName() !== ':memory:'
            || ! str_starts_with((string) $account->name, 'Synthetic Buffer ')) {
            throw new LogicException('A non-fixture account cannot use this Buffer transport.');
        }
    }

    private function restrictReadyVideo(BufferAccount $account): void
    {
        $this->restrict($account);
        if ($account->name !== 'Synthetic Buffer Ready Video') {
            throw new LogicException('Only the dedicated Ready Video fixture account may use this path.');
        }
    }
}
