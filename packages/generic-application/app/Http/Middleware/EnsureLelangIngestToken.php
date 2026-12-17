<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

class EnsureLelangIngestToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('lelang.ingest_token', '');
        $provided = (string) $request->bearerToken();

        if ($expected !== '' && $provided !== '' && hash_equals($expected, $provided)) {
            return $next($request);
        }

        if ($this->isAuthorizedGitHubIngestRun($request, $provided)) {
            return $next($request);
        }

        if ($expected === '') {
            return response()->json([
                'error' => 'Lelang ingest is not configured on this server.',
            ], 503);
        }

        return response()->json([
            'error' => 'Unauthorized: invalid ingest token.',
        ], 401);
    }

    /**
     * Allow the repository's dedicated staged-ingest workflow to use its
     * short-lived GITHUB_TOKEN while that exact production run is active.
     */
    private function isAuthorizedGitHubIngestRun(Request $request, string $provided): bool
    {
        $runId = (string) $request->header('X-GitHub-Run-ID', '');
        $repository = (string) $request->header('X-GitHub-Repository', '');

        if ($provided === '' || $repository !== 'fixture-owner/fixture-project' || ! preg_match('/^\d+$/', $runId)) {
            return false;
        }

        try {
            $response = Http::withToken($provided)
                ->acceptJson()
                ->withHeaders(['X-GitHub-Api-Version' => '2022-11-28'])
                ->timeout(10)
                ->get("https://ci.fixture.invalid/repos/fixture-owner/fixture-project/actions/runs/{$runId}");

            if (! $response->successful()) {
                return false;
            }

            $run = $response->json();

            return data_get($run, 'repository.full_name') === 'fixture-owner/fixture-project'
                && data_get($run, 'head_branch') === 'fixture-main'
                && data_get($run, 'path') === '.github/workflows/fixture-ingest.yml'
                && in_array(data_get($run, 'event'), ['push', 'workflow_dispatch'], true)
                && in_array(data_get($run, 'status'), ['queued', 'in_progress'], true);
        } catch (\Throwable) {
            return false;
        }
    }
}
