<?php

namespace App\Http\Controllers\Oauth;

use App\Http\Controllers\Controller;
use App\Jobs\SyncPropertiesToRumahpost;
use App\Models\RumahpostConnection;
use App\Services\Rumahpost\RumahpostClient;
use App\Services\Rumahpost\RumahpostConfig;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Authorization-code flow against RumahPost.
 *
 *   /oauth/rumahpost/redirect  → store a CSRF state, send the user to
 *                                RumahPost's consent screen
 *   /oauth/rumahpost/callback  → validate the state, exchange the one-time code
 *                                for a long-lived token, store the connection,
 *                                queue the first full sync
 *
 * Disconnect and re-sync are actions on the settings page rather than routes
 * here: only the two OAuth legs need a fixed URL that RumahPost redirects to.
 *
 * The user authenticates on rumahpost.com, so property never sees a RumahPost
 * password. Shaped after ThreadsOAuthController, which is how OAuth already
 * works in this app.
 */
class RumahpostOAuthController extends Controller
{
    public function redirect(Request $request): RedirectResponse
    {
        if (! RumahpostConfig::enabled()) {
            return $this->backWithError(
                'Integrasi RumahPost belum dikonfigurasi. Set PROPERTY_CLIENT_ID dan PROPERTY_CLIENT_SECRET di server.'
            );
        }

        $state = Str::random(40);
        $request->session()->put('oauth.rumahpost.state', $state);
        $request->session()->put('oauth.rumahpost.user_id', auth()->id());

        $url = RumahpostConfig::authorizeUrl().'?'.http_build_query([
            'client_id' => RumahpostConfig::clientId(),
            'redirect_uri' => RumahpostConfig::redirectUri(),
            'state' => $state,
            // Required by RumahPost's authorize page: without it the consent
            // screen refuses the request rather than rendering.
            'source_user_id' => (string) auth()->id(),
        ]);

        return redirect()->away($url);
    }

    public function callback(Request $request, RumahpostClient $client): RedirectResponse
    {
        $expectedState = $request->session()->pull('oauth.rumahpost.state');
        $ownerUserId = $request->session()->pull('oauth.rumahpost.user_id') ?? auth()->id();
        $providedState = (string) $request->query('state', '');

        // No state in session is as suspect as a wrong one — both mean this
        // callback did not come from a flow property started.
        if (! is_string($expectedState) || $expectedState === '' || ! hash_equals($expectedState, $providedState)) {
            return $this->backWithError('Otorisasi tidak valid (state tidak cocok). Silakan ulangi koneksi.');
        }

        if (! RumahpostConfig::enabled()) {
            return $this->backWithError('Integrasi RumahPost belum dikonfigurasi di server.');
        }

        if ($request->has('error')) {
            return $this->backWithError(
                'RumahPost menolak otorisasi: '.$request->query('error_description', $request->query('error'))
            );
        }

        $code = (string) $request->query('code', '');
        if ($code === '') {
            return $this->backWithError('Tidak ada code dari RumahPost. Coba lagi.');
        }

        try {
            $token = $client->exchangeCode($code);
        } catch (\Throwable $e) {
            Log::error('rumahpost.oauth.token_exchange_failed', ['error' => $e->getMessage()]);

            return $this->backWithError('Gagal menukar code dengan token RumahPost. Coba ulangi koneksi.');
        }

        // Keyed on user_id, which is unique: re-connecting replaces the old
        // connection instead of running two in parallel.
        $connection = RumahpostConnection::updateOrCreate(
            ['user_id' => $ownerUserId],
            [
                'rumahpost_agent_id' => (string) ($token['agent']['id'] ?? ''),
                'agent_name' => $token['agent']['name'] ?? null,
                'agent_email' => $token['agent']['email'] ?? null,
                'access_token' => $token['access_token'],
                'plan_code' => $token['plan']['code'] ?? null,
                'max_active_listings' => $token['plan']['maxActiveListings'] ?? null,
                'connected_at' => now(),
                'last_error' => null,
                'last_error_at' => null,
            ],
        );

        // First sync is full: RumahPost holds nothing for this connection yet,
        // and full mode is what establishes the whole eligible set at once.
        SyncPropertiesToRumahpost::dispatch($connection->id, 'full');

        return redirect()
            ->route('filament.dashboard.pages.rumahpost')
            ->with('success', 'Akun RumahPost '.($connection->agent_name ?: $connection->agent_email ?: '').' berhasil terhubung. Sinkronisasi pertama sedang diproses.');
    }

    protected function backWithError(string $message): RedirectResponse
    {
        return redirect()
            ->route('filament.dashboard.pages.rumahpost')
            ->with('error', $message);
    }
}
