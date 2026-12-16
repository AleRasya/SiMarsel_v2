<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    /**
     * Login only checks is_active once, so a session opened before the account was deactivated ends here.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::user()?->is_active === false) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort(403, 'Akun Anda nonaktif. Hubungi Admin.');
        }

        return $next($request);
    }
}
