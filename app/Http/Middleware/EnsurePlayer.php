<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alleen admin en members die niet geblokkeerd zijn mogen de app gebruiken.
 * Wie dat niet (meer) is, wordt direct uitgelogd.
 */
class EnsurePlayer
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->canUseApp()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'Deze app is alleen voor spelers van TripleB.']);
        }

        return $next($request);
    }
}
