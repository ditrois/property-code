<?php

namespace App\Services\Rumahpost;

use RuntimeException;

/**
 * RumahPost answered 401: the token was revoked, from either side.
 *
 * There is no refresh token by design, so this is terminal — retrying cannot
 * make a revoked token work again. Callers drop the connection and stop.
 */
class RumahpostUnauthorized extends RuntimeException {}
