<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ImpersonationController extends Controller
{
    public const SESSION_KEY = 'impersonator_id';

    public function start(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();

        abort_unless($actor && $actor->role === 'Admin', 403);
        abort_if($actor->id === $user->id, 422, 'Cannot impersonate yourself.');
        abort_if($request->session()->has(self::SESSION_KEY), 422, 'Already impersonating.');

        $request->session()->put(self::SESSION_KEY, $actor->id);
        Auth::login($user);

        return redirect('/dashboard');
    }

    public function stop(Request $request): RedirectResponse
    {
        $originalId = $request->session()->pull(self::SESSION_KEY);
        abort_unless($originalId, 422, 'Not currently impersonating.');

        $original = User::find($originalId);
        abort_unless($original, 422, 'Original user no longer exists.');

        Auth::login($original);

        return redirect('/dashboard/users');
    }
}
