<?php

namespace App\Services\Rumahpost;

use RuntimeException;

/**
 * Any non-2xx from RumahPost other than a 401 — including 409 (idempotency key
 * reused with a different body), 422 (malformed payload), 429 and 5xx.
 *
 * Worth retrying, unlike RumahpostUnauthorized, so this carries the status and
 * any Retry-After the caller needs to decide how long to wait.
 */
class RumahpostRequestFailed extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }
}
