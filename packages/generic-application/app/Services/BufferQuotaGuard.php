<?php

namespace App\Services;

use App\Models\BufferAccount;
use App\Models\BufferPost;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;

/** Durable quota evidence, separate from cache expiry and posting success. */
class BufferQuotaGuard
{
    public const VERSION = 'buffer-quota-v2';

    private const WINDOWS = ['15m' => 900, '24h' => 86400, '30d' => 2592000];

    public static function isQuotaError(?string $error): bool
    {
        return str_contains((string) $error, 'RATE_LIMIT_EXCEEDED')
            || (bool) preg_match('/Buffer API HTTP 429\b/', (string) $error);
    }

    public static function isThirtyDayError(?string $error): bool
    {
        return self::isQuotaError($error) && (bool) preg_match('/"window"\s*:\s*"30d"/', (string) $error);
    }

    /** Personal API keys in the same configured Buffer organization share quota. */
    public function accountIds(BufferAccount $account): array
    {
        if (! $account->exists) {
            return [];
        }

        return filled($account->organization_id)
            ? BufferAccount::where('organization_id', $account->organization_id)->pluck('id')->all()
            : [$account->id];
    }

    public function scopeKey(BufferAccount $account): string
    {
        // Stable when a sibling key is added; do not split a lock/throttle
        // merely because the set of configured accounts changed.
        return hash('sha256', filled($account->organization_id)
            ? 'organization:'.$account->organization_id : 'account:'.$account->id);
    }

    /** Unknown reset time is a hold, never a guessed reset date. Read-only. */
    public function blockedState(BufferAccount $account): ?array
    {
        $ids = $this->accountIds($account);
        if ($ids === []) {
            return null;
        }
        $states = BufferAccount::whereIn('id', $ids)->pluck('api_quota_state')->filter()->values();
        if ($states->isNotEmpty()) {
            // A known sibling timer takes precedence: unknown metadata on
            // another key must never permit probing inside that timer.
            return $states->filter(fn ($s) => filled($s['until'] ?? null) && CarbonImmutable::parse($s['until'])->isFuture())
                ->sortByDesc(fn ($s) => CarbonImmutable::parse($s['until'])->getTimestamp())->first()
                ?? $states->first(fn ($s) => $s['needs_review'] ?? false);
        }

        // Legacy rows remain untouched. A later accepted post is positive
        // recovery evidence; silence or closing a GitHub issue is not.
        $success = BufferPost::whereIn('buffer_account_id', $ids)->where('status', BufferPost::STATUS_POSTED)->max('posted_at');
        $failures = BufferPost::whereIn('buffer_account_id', $ids)
            ->where('status', BufferPost::STATUS_FAILED)->whereNotNull('failed_at')
            ->when($success, fn ($q) => $q->where('failed_at', '>', $success))
            ->where(fn ($q) => $q->where('error_message', 'like', '%RATE_LIMIT_EXCEEDED%')->orWhere('error_message', 'like', 'Buffer API HTTP 429:%'))
            ->latest('failed_at')->get(['error_message', 'failed_at']);
        $legacy = collect();
        foreach ($failures as $failure) {
            $window = self::windowFromError($failure->error_message);
            $until = $window ? CarbonImmutable::instance($failure->failed_at)->addSeconds(self::WINDOWS[$window]) : null;
            if (! $until || $until->isFuture()) {
                $legacy->push(['window' => $window, 'until' => $until?->toIso8601String(), 'needs_review' => $until === null,
                    'source' => $window ? 'legacy_declared_window_fallback' : 'legacy_truncated_unknown', 'observed_at' => $failure->failed_at->toIso8601String()]);
            }
        }

        return $legacy->filter(fn ($s) => filled($s['until']))->sortByDesc(fn ($s) => CarbonImmutable::parse($s['until'])->getTimestamp())->first()
            ?? $legacy->first(fn ($s) => $s['needs_review']);
    }

    public function blockedUntil(BufferAccount $account): ?CarbonImmutable
    {
        $state = $this->blockedState($account);

        return filled($state['until'] ?? null) ? CarbonImmutable::parse($state['until']) : null;
    }

    public function canProbeMetadata(BufferAccount $account): bool
    {
        $state = $this->blockedState($account);

        return ($state['needs_review'] ?? false)
            && (! filled($state['until'] ?? null) || CarbonImmutable::parse($state['until'])->isPast());
    }

    public function description(BufferAccount $account): string
    {
        $state = $this->blockedState($account);
        if (! $state) {
            return 'Tidak ada jeda kuota aktif; bukan bukti posting berhasil.';
        }

        return ($state['needs_review'] ?? false)
            ? 'Posting otomatis dijeda: window/reset kuota tidak tersimpan. Perlu verifikasi metadata baca-saja; jangan menebak tanggal atau retry posting.'
            : 'Posting otomatis dijeda sampai '.CarbonImmutable::parse($state['until'])->setTimezone(config('app.timezone'))->format('d M Y H:i:s T')
                .' ('.($state['window'] ?? 'window tidak diketahui').'; '.$state['source'].'). Waktu lewat bukan bukti recovery.';
    }

    public function observeResponse(BufferAccount $account, Response $response, bool $probe = false, ?CarbonImmutable $requestStartedAt = null): void
    {
        if (! $account->exists) {
            return;
        }
        $metadata = self::responseMetadata($response);
        $limited = $response->status() === 429 || collect($response->json('errors') ?? [])->contains(fn ($e) => data_get($e, 'extensions.code') === 'RATE_LIMIT_EXCEEDED');
        $exhausted = array_filter($metadata['policies'], fn ($p) => $p['remaining'] === 0 && $p['seconds'] > 0);
        $windows = array_column($metadata['policies'], 'window_seconds');
        sort($windows);
        $healthyHeaders = $response->successful() && $windows === [900, 86400, 2592000]
            && collect($metadata['policies'])->every(fn ($p) => $p['remaining'] > 0);
        if ($healthyHeaders && ! $probe && $this->blockedState($account)) {
            // A late in-flight healthy response must not clear a newer hold.
            return;
        }
        if (! $limited && $exhausted === [] && ! $healthyHeaders) {
            return;
        }

        $until = $metadata['until'];
        $window = $metadata['window'];
        $source = 'response_headers';
        if ($limited && ! $until && isset(self::WINDOWS[$window ?? ''])) {
            $until = CarbonImmutable::now()->addSeconds(self::WINDOWS[$window])->toISOString();
            $source = 'declared_window_fallback';
        }
        $state = ['window' => $window, 'until' => $until, 'needs_review' => $limited && ! $until,
            'source' => $limited && ! $until ? 'unknown_reset' : $source, 'observed_at' => CarbonImmutable::now()->toISOString()];
        // Serialize sibling-key updates; never rewrite post history, tokens,
        // account activation, or scheduling settings.
        DB::transaction(function () use ($account, $state, $healthyHeaders, $limited, $probe, $requestStartedAt) {
            $accounts = BufferAccount::whereIn('id', $this->accountIds($account))->orderBy('id')->lockForUpdate()->get();
            if ($healthyHeaders && ! $limited) {
                foreach ($accounts as $sibling) {
                    $prior = $sibling->api_quota_state;
                    $active = ($prior['needs_review'] ?? false) || (filled($prior['until'] ?? null) && CarbonImmutable::parse($prior['until'])->isFuture());
                    if ($active && (! $probe || (filled($prior['observed_at'] ?? null) && $requestStartedAt && CarbonImmutable::parse($prior['observed_at'])->greaterThan($requestStartedAt)))) {
                        return; // A newer in-flight failure wins over a healthy query.
                    }
                }
            }
            foreach ($accounts as $sibling) {
                $prior = $sibling->api_quota_state;
                if (filled($prior['until'] ?? null) && CarbonImmutable::parse($prior['until'])->isFuture()
                    && (! $state['until'] || CarbonImmutable::parse($prior['until'])->greaterThan(CarbonImmutable::parse($state['until'])))) {
                    $state['until'] = $prior['until'];
                    $state['window'] = $prior['window'];
                    $state['source'] = $prior['source'];
                }
            }
            foreach ($accounts as $sibling) {
                $sibling->forceFill(['api_quota_state' => $state])->saveQuietly();
            }
        });
    }

    /** Compact complete quota metadata precedes bounded human text. */
    public static function failureMessage(Response $response): string
    {
        $m = self::responseMetadata($response);
        $error = collect($response->json('errors') ?? [])->first(fn ($e) => data_get($e, 'extensions.code') === 'RATE_LIMIT_EXCEEDED');

        return 'Buffer API HTTP '.$response->status().': '.json_encode([
            'code' => 'RATE_LIMIT_EXCEEDED', 'window' => $m['window'], 'retry_after_until' => $m['until'],
            'message' => mb_substr((string) ($error['message'] ?? 'Buffer API request quota exceeded'), 0, 200),
        ], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private static function windowFromError(?string $error): ?string
    {
        preg_match('/"window"\s*:\s*"(15m|24h|30d)"/', (string) $error, $match);

        return $match[1] ?? null;
    }

    /** Whitelist counters only. Do not store credentials or partition keys. */
    public static function responseMetadata(Response $response): array
    {
        $now = CarbonImmutable::now();
        $until = null;
        $retry = trim((string) $response->header('Retry-After'));
        if (preg_match('/^\d{1,9}$/', $retry) && (int) $retry > 0) {
            $until = $now->addSeconds((int) $retry);
        } elseif ($retry !== '') {
            try {
                $date = CarbonImmutable::createFromFormat('D, d M Y H:i:s \G\M\T', $retry, 'UTC');
                $until = $date && $date->isFuture() ? $date : null;
            } catch (\Throwable) {
                // Malformed header is not permission to guess a shorter wait.
            }
        }
        $headers = array_change_key_case($response->headers(), CASE_LOWER);
        $definitions = [];
        foreach ($headers['ratelimit-policy'] ?? [] as $line) {
            preg_match_all('/"([^"\r\n]+)"\s*;[^,]*?\bw\s*=\s*(\d+)/', $line, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $definitions[$match[1]] = (int) $match[2];
            }
        }
        $policies = [];
        foreach ($headers['ratelimit'] ?? [] as $line) {
            foreach (preg_split('/,\s*(?=")/', $line) as $part) {
                if (! preg_match('/^\s*"([^"\r\n]+)"/', $part, $name)
                    || ! preg_match('/;\s*r\s*=\s*(\d+)/', $part, $remaining)
                    || ! preg_match('/;\s*t\s*=\s*(\d{1,9})/', $part, $seconds)) {
                    continue;
                }
                $policies[] = ['window_seconds' => $definitions[$name[1]] ?? null, 'remaining' => (int) $remaining[1], 'seconds' => (int) $seconds[1]];
                if ((int) $remaining[1] === 0 && (int) $seconds[1] > 0) {
                    $candidate = $now->addSeconds((int) $seconds[1]);
                    $until = ! $until || $candidate->greaterThan($until) ? $candidate : $until;
                }
            }
        }
        $error = collect($response->json('errors') ?? [])->first(fn ($e) => data_get($e, 'extensions.code') === 'RATE_LIMIT_EXCEEDED');
        $window = in_array(data_get($error, 'extensions.window'), array_keys(self::WINDOWS), true) ? $error['extensions']['window'] : null;
        if (! $window) {
            foreach ($policies as $policy) {
                if ($policy['remaining'] === 0) {
                    $window = array_search($policy['window_seconds'], self::WINDOWS, true) ?: null;
                }
            }
        }

        return ['window' => $window, 'until' => $until?->toISOString(), 'policies' => $policies];
    }
}
