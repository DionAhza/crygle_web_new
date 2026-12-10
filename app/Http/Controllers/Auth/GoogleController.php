<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Spatie\Permission\Models\Role;
use Throwable;

class GoogleController extends Controller
{
    /** Mengarahkan pengguna ke halaman persetujuan Google. */
    public function redirect(Request $request): RedirectResponse
    {
        if ($missing = $this->missingConfig()) {
            return redirect()->route('login')->withErrors(['email' => $missing]);
        }

        // "state" OAuth disimpan di sesi pada host yang sedang dibuka, sedangkan Google mengembalikan
        // pengguna ke host pada GOOGLE_REDIRECT_URI. Bila hostnya beda (mis. 127.0.0.1 vs localhost),
        // cookie sesi tidak ikut terkirim dan callback gagal dengan InvalidStateException.
        if ($canonical = $this->redirectToCanonicalHost($request)) {
            return $canonical;
        }

        return Socialite::driver('google')->redirect();
    }

    /** Menerima hasil login dari Google, lalu menautkan atau membuat akun. */
    public function callback(Request $request): RedirectResponse
    {
        if ($missing = $this->missingConfig()) {
            return redirect()->route('login')->withErrors(['email' => $missing]);
        }

        // Pengguna menekan "Batal" / menolak izin di Google (?error=access_denied): bukan kegagalan teknis.
        if ($request->filled('error')) {
            Log::info('google_oauth.denied', ['error' => Str::limit((string) $request->query('error'), 50, '')]);

            return $this->failed('Login dengan Google dibatalkan. Silakan coba lagi.');
        }

        try {
            $google = Socialite::driver('google')->user();
        } catch (InvalidStateException $e) {
            // Validasi state bawaan Socialite tetap aktif; di sini hanya mencatat penyebab yang mungkin.
            Log::warning('google_oauth.invalid_state', $this->stateDiagnostics($request));

            $message = 'Sesi login Google tidak ditemukan atau sudah kedaluwarsa. Silakan coba lagi dari halaman login.';
            if (config('app.debug')) {
                $message .= ' (Detail: '.class_basename($e).' — sesi tidak terbawa ke callback. Pastikan alamat yang dibuka di browser '
                    .'memiliki host yang sama dengan GOOGLE_REDIRECT_URI, dan cookie sesi tidak diblokir.)';
            }

            return $this->failed($message);
        } catch (Throwable $e) {
            report($e);

            $message = 'Login dengan Google dibatalkan atau gagal. Silakan coba lagi.';
            if (config('app.debug')) {
                $message .= ' (Detail: '.class_basename($e).' — '.Str::limit($e->getMessage(), 200).')';
            }

            return $this->failed($message);
        }

        $email = Str::lower(trim((string) $google->getEmail()));

        // Hanya percaya alamat email yang sudah diverifikasi oleh Google
        // (mencegah pengambilalihan akun lewat email yang belum terverifikasi).
        if ($email === '' || ! filter_var($google->user['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return redirect()->route('login')->withErrors(['email' => 'Email akun Google Anda belum terverifikasi.']);
        }

        $user = User::where('google_id', $google->getId())->first()
            ?? User::where('email', $email)->first();

        if ($user) {
            // Akun sudah ada (manual/dibuat Admin): tautkan Google, role tidak diubah.
            $user->forceFill([
                'google_id' => $user->google_id ?: $google->getId(),
                'avatar_url' => $user->avatar_url ?: $google->getAvatar(),
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();
        } else {
            $user = User::create([
                'name' => $google->getName() ?: Str::before($email, '@'),
                'email' => $email,
                // Pengguna Google tidak memakai password; isi acak agar kolom tetap terisi.
                // Mereka dapat membuat password lewat fitur "Lupa Password".
                'password' => Str::random(40),
                'avatar_url' => $google->getAvatar(),
            ]);
            $user->forceFill(['google_id' => $google->getId(), 'email_verified_at' => now()])->save();
            $user->assignRole(Role::findOrCreate('student', 'web'));
            app(\App\Services\ReferralService::class)->attach($user, request()->session()->pull('referral_code'));
        }

        Auth::login($user, remember: true);
        request()->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    private function failed(string $message): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['email' => $message]);
    }

    /**
     * Jika host permintaan berbeda dengan host pada GOOGLE_REDIRECT_URI, arahkan ulang ke host yang benar
     * sebelum OAuth dimulai, sehingga sesi (dan "state") dibuat di host yang sama dengan callback.
     * Tujuan dibangun hanya dari konfigurasi (bukan dari input pengguna), jadi bukan open redirect.
     */
    private function redirectToCanonicalHost(Request $request): ?RedirectResponse
    {
        $redirect = parse_url((string) config('services.google.redirect'));
        $canonicalHost = strtolower((string) ($redirect['host'] ?? ''));

        // URI relatif (tanpa host) memakai host permintaan saat ini, jadi sudah konsisten.
        if ($canonicalHost === '' || strtolower($request->getHost()) === $canonicalHost) {
            return null;
        }

        // Penanda "canonical" mencegah loop tak berujung bila proxy mengubah header Host.
        if ($request->query('canonical') === '1') {
            Log::warning('google_oauth.host_mismatch', [
                'request_host' => $request->getHost(),
                'redirect_host' => $canonicalHost,
            ]);

            return null;
        }

        $origin = ($redirect['scheme'] ?? 'http').'://'.$canonicalHost.(isset($redirect['port']) ? ':'.$redirect['port'] : '');

        return redirect()->away($origin.$request->getPathInfo().'?'.http_build_query(array_merge($request->query(), ['canonical' => '1'])));
    }

    /** Konteks aman (tanpa secret/token/nilai state) untuk menelusuri penyebab InvalidStateException. */
    private function stateDiagnostics(Request $request): array
    {
        return [
            'request_host' => $request->getHost(),
            'redirect_host' => parse_url((string) config('services.google.redirect'), PHP_URL_HOST) ?: '(relatif)',
            'scheme' => $request->getScheme(),
            'session_cookie_sent' => $request->hasCookie((string) config('session.cookie')),
            'session_has_state' => $request->hasSession() && $request->session()->has('state'),
            'has_state_param' => $request->has('state'),
            'session_driver' => config('session.driver'),
            'session_domain' => config('session.domain'),
            'session_secure' => config('session.secure'),
            'session_same_site' => config('session.same_site'),
        ];
    }

    /** Pesan konfigurasi yang jelas jika kunci Google belum terbaca; null jika sudah lengkap. */
    private function missingConfig(): ?string
    {
        $missing = collect(['GOOGLE_CLIENT_ID' => 'services.google.client_id', 'GOOGLE_CLIENT_SECRET' => 'services.google.client_secret'])
            ->filter(fn ($key) => blank(config($key)))
            ->keys();

        if ($missing->isEmpty()) {
            return null;
        }

        return 'Login dengan Google belum dikonfigurasi: '.$missing->implode(' dan ').' belum terbaca. '
            .'Pastikan sudah diisi di file .env (bukan .env.example), lalu jalankan "php artisan config:clear".';
    }
}
