<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Menyimpan kode referral dari tautan (?ref=KODE) ke sesi sampai pengguna mendaftar. */
class CaptureReferralCode
{
    public function handle(Request $request, Closure $next): Response
    {
        $ref = $request->query('ref');

        if (is_string($ref) && preg_match('/^[A-Za-z0-9]{4,12}$/', $ref) && $request->hasSession()) {
            $request->session()->put('referral_code', strtoupper($ref));
        }

        return $next($request);
    }
}
