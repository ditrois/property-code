<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureApiWriteToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('api.write_token', '');

        if ($expected === '') {
            return response()->json([
                'error' => 'API write token is not configured on this server.',
            ], 503);
        }

        $provided = (string) ($request->bearerToken() ?? $request->header('X-API-Token', ''));

        if ($provided === '' || ! hash_equals($expected, $provided)) {
            return response()->json([
                'error' => 'Unauthorized: invalid API write token.',
            ], 401);
        }

        return $next($request);
    }
}
