<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->account_status !== 'Active') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => 'Your account has been suspended. Contact the RoadSafe IT officer to restore it.',
            ]);
        }

        // Force users with temporary passwords to change them.
        if (
            $user &&
            $user->must_change_password &&
            !$request->routeIs('password.change', 'password.update-first', 'logout')
        ) {
            return redirect()->route('password.change');
        }

        return $next($request);
    }
}
