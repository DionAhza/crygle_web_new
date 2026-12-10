<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class GoogleLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        // Redirect URI dibuat relatif agar tes tidak bergantung pada GOOGLE_REDIRECT_URI di .env pengembang.
        config([
            'services.google.client_id' => 'id',
            'services.google.client_secret' => 'secret',
            'services.google.redirect' => '/auth/google/callback',
        ]);
    }

    private function fakeGoogle(array $overrides = [], bool $verified = true): void
    {
        $data = array_merge(['id' => 'g-123', 'name' => 'Budi Google', 'email' => 'budi@gmail.com', 'avatar' => 'https://lh3.googleusercontent.com/a.png'], $overrides);
        $user = (new SocialiteUser)->map($data);
        $user->user = ['email_verified' => $verified];

        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->andReturn($user);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    public function test_button_is_always_clickable_and_explains_missing_config(): void
    {
        $this->get('/login')->assertOk()->assertSee(route('auth.google'), false)->assertDontSee('Segera');

        config(['services.google.client_id' => null]);
        $this->get('/login')->assertOk()->assertSee(route('auth.google'), false);
        $this->get(route('auth.google'))->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'Login dengan Google belum dikonfigurasi: GOOGLE_CLIENT_ID belum terbaca. Pastikan sudah diisi di file .env (bukan .env.example), lalu jalankan "php artisan config:clear".']);
    }

    public function test_redirect_goes_to_google(): void
    {
        $response = $this->get(route('auth.google'));

        $response->assertRedirect();
        $this->assertStringStartsWith('https://accounts.google.com/', $response->headers->get('Location'));
    }

    public function test_new_google_user_becomes_verified_student(): void
    {
        $this->fakeGoogle();

        $this->get(route('auth.google.callback'))->assertRedirect(route('dashboard'));

        $user = User::where('email', 'budi@gmail.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->hasRole('student'));
        $this->assertSame(['student'], $user->getRoleNames()->all());
        $this->assertSame('g-123', $user->google_id);
        $this->assertSame('Budi Google', $user->name);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->avatar_url);

        // langsung bisa membuka area terproteksi 'verified'
        $this->get('/dashboard')->assertRedirect(route('student.courses'));
        $this->get(route('student.courses'))->assertOk();
    }

    public function test_existing_manual_account_is_linked_not_duplicated_and_keeps_role(): void
    {
        $mentor = User::factory()->unverified()->create(['email' => 'budi@gmail.com']);
        $mentor->assignRole('mentor');
        $this->fakeGoogle(['email' => 'Budi@Gmail.com']);

        $this->get(route('auth.google.callback'))->assertRedirect(route('dashboard'));

        $this->assertSame(1, User::count());
        $mentor->refresh();
        $this->assertAuthenticatedAs($mentor);
        $this->assertSame('g-123', $mentor->google_id);
        $this->assertNotNull($mentor->email_verified_at);
        $this->assertSame(['mentor'], $mentor->getRoleNames()->all());
    }

    public function test_returning_google_user_is_found_by_google_id_even_if_email_changed(): void
    {
        $user = User::factory()->create(['email' => 'lama@example.com']);
        $user->forceFill(['google_id' => 'g-123'])->save();
        $this->fakeGoogle(['email' => 'baru@gmail.com']);

        $this->get(route('auth.google.callback'))->assertRedirect(route('dashboard'));

        $this->assertSame(1, User::count());
        $this->assertAuthenticatedAs($user);
    }

    public function test_unverified_google_email_is_rejected(): void
    {
        User::factory()->create(['email' => 'korban@gmail.com']);
        $this->fakeGoogle(['email' => 'korban@gmail.com'], verified: false);

        $this->get(route('auth.google.callback'))->assertRedirect(route('login'))->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertNull(User::where('email', 'korban@gmail.com')->first()->google_id);
    }

    public function test_provider_failure_redirects_to_login_with_message(): void
    {
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->andThrow(new RuntimeException('state mismatch'));
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->get(route('auth.google.callback'))->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_oauth_state_survives_between_redirect_and_callback(): void
    {
        // Memakai driver Socialite asli (bukan mock): state harus tersimpan di sesi sebelum redirect ke Google
        // dan sesi yang sama harus tersedia saat callback.
        $response = $this->get(route('auth.google'));
        $location = $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->assertStringStartsWith('https://accounts.google.com/', $location);
        $this->assertNotEmpty($query['state'] ?? null);
        $this->assertSame($query['state'], session('state'));

        // Klien HTTP palsu untuk token + profil Google (tanpa jaringan). Driver dibuat ulang agar memakai request callback.
        config(['services.google.guzzle' => ['handler' => HandlerStack::create(new MockHandler([
            new Response(200, [], json_encode(['access_token' => 'tok', 'expires_in' => 3600])),
            new Response(200, [], json_encode([
                'sub' => 'g-777', 'email' => 'siswa@gmail.com', 'email_verified' => true,
                'name' => 'Siswa Google', 'picture' => 'https://lh3.googleusercontent.com/p.png',
            ])),
        ]))]]);
        Socialite::forgetDrivers();

        $this->get(route('auth.google.callback', ['state' => $query['state'], 'code' => 'kode']))
            ->assertRedirect(route('dashboard'));

        $user = User::where('email', 'siswa@gmail.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('g-777', $user->google_id);
        $this->assertTrue($user->hasRole('student'));
    }

    public function test_callback_without_session_state_is_rejected_with_clear_message(): void
    {
        $this->get(route('auth.google.callback', ['state' => 'palsu', 'code' => 'kode']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertStringContainsString('Sesi login Google', session('errors')->first('email'));
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_user_denying_access_at_google_gets_a_friendly_message_without_calling_provider(): void
    {
        Socialite::shouldReceive('driver')->never();

        $this->get(route('auth.google.callback', ['error' => 'access_denied']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'Login dengan Google dibatalkan. Silakan coba lagi.']);

        $this->assertGuest();
    }

    public function test_redirect_from_a_different_host_goes_to_the_redirect_uri_host_first(): void
    {
        config(['services.google.redirect' => 'http://localhost:8000/auth/google/callback']);

        // Dibuka lewat 127.0.0.1 padahal redirect URI memakai localhost: sesi harus dibuat di host yang benar.
        $this->get('http://127.0.0.1:8000/auth/google?ref=ABC123')
            ->assertRedirect('http://localhost:8000/auth/google?ref=ABC123&canonical=1');
        $this->assertNull(session('state'));

        // Di host yang benar, OAuth berjalan dan state tersimpan.
        $response = $this->get('http://localhost:8000/auth/google?ref=ABC123&canonical=1');
        $this->assertStringStartsWith('https://accounts.google.com/', $response->headers->get('Location'));
        $this->assertNotEmpty(session('state'));
    }

    public function test_canonical_marker_prevents_redirect_loop(): void
    {
        config(['services.google.redirect' => 'http://localhost:8000/auth/google/callback']);

        // Penanda sudah ada tetapi host masih berbeda (mis. proxy mengubah Host): jangan redirect lagi.
        $response = $this->get('http://127.0.0.1:8000/auth/google?canonical=1');

        $this->assertStringStartsWith('https://accounts.google.com/', $response->headers->get('Location'));
    }

    public function test_authenticated_users_cannot_use_google_routes(): void
    {
        $this->actingAs(User::factory()->create())->get(route('auth.google'))->assertRedirect();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_google_user_password_is_not_guessable_login(): void
    {
        $this->fakeGoogle();
        $this->get(route('auth.google.callback'));
        auth()->logout();

        $this->post('/login', ['email' => 'budi@gmail.com', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
