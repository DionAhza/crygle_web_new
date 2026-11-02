<?php

namespace Tests\Feature\Affiliate;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Merchandise;
use App\Models\Referral;
use App\Models\User;
use App\Services\MidtransService;
use App\Services\PointService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AffiliateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['crygle.referral_bonus_points' => 250, 'crygle.point_value_idr' => 100, 'crygle.min_payable_idr' => 1000]);
    }

    private function user(string $role): User
    {
        return tap(User::factory()->create(), fn ($u) => $u->assignRole($role));
    }

    private function paidCourse(int $price = 100000): Course
    {
        return Course::factory()->create(['mentor_id' => $this->user('mentor')->id, 'price' => $price]);
    }

    private function register(string $email, ?string $ref = null): User
    {
        $url = '/register'.($ref ? '?ref='.$ref : '');
        $this->get($url);
        $this->post('/register', [
            'name' => 'Teman Baru', 'email' => $email, 'password' => 'password-123',
            'password_confirmation' => 'password-123', 'terms' => '1',
        ]);
        auth()->logout();

        return User::where('email', $email)->firstOrFail();
    }

    public function test_every_user_gets_unique_referral_code(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();

        $this->assertMatchesRegularExpression('/^[A-Z0-9]{8}$/', $a->referral_code);
        $this->assertNotSame($a->referral_code, $b->referral_code);
        $this->assertSame(0, $a->points_balance);
    }

    public function test_registration_via_referral_link_creates_pending_referral(): void
    {
        $referrer = $this->user('student');

        $friend = $this->register('teman@example.com', $referrer->referral_code);

        $this->assertDatabaseHas('referrals', ['referrer_id' => $referrer->id, 'referred_id' => $friend->id, 'status' => 'pending']);
    }

    public function test_invalid_referral_code_is_ignored_and_registration_still_works(): void
    {
        $friend = $this->register('teman2@example.com', 'ZZZZZZZZ');

        $this->assertNotNull($friend);
        $this->assertSame(0, Referral::count());
    }

    public function test_referrer_earns_bonus_once_when_friend_pays_paid_course(): void
    {
        $referrer = $this->user('student');
        $friend = $this->user('student');
        Referral::create(['referrer_id' => $referrer->id, 'referred_id' => $friend->id]);

        $enrollment = Enrollment::factory()->create([
            'student_id' => $friend->id, 'course_id' => $this->paidCourse()->id, 'payment_status' => 'pending',
        ]);
        $this->assertSame(0, $referrer->fresh()->points_balance);

        $enrollment->update(['payment_status' => 'paid']);
        $this->assertSame(250, $referrer->fresh()->points_balance);
        $this->assertDatabaseHas('referrals', ['referred_id' => $friend->id, 'status' => 'successful', 'points_awarded' => 250]);
        $this->assertDatabaseHas('point_histories', ['user_id' => $referrer->id, 'amount' => 250, 'type' => 'referral_bonus']);

        // Pembelian kedua tidak menambah bonus lagi.
        $second = Enrollment::factory()->create([
            'student_id' => $friend->id, 'course_id' => $this->paidCourse()->id, 'payment_status' => 'pending',
        ]);
        $second->update(['payment_status' => 'paid']);
        $this->assertSame(250, $referrer->fresh()->points_balance);
    }

    public function test_free_course_does_not_trigger_bonus(): void
    {
        $referrer = $this->user('student');
        $friend = $this->user('student');
        Referral::create(['referrer_id' => $referrer->id, 'referred_id' => $friend->id]);

        $enrollment = Enrollment::factory()->create(['student_id' => $friend->id, 'course_id' => $this->paidCourse(0)->id, 'payment_status' => 'pending']);
        $enrollment->update(['payment_status' => 'paid']);

        $this->assertSame(0, $referrer->fresh()->points_balance);
        $this->assertSame('pending', Referral::first()->status);
    }

    public function test_affiliate_page_shows_link_and_stats(): void
    {
        $student = $this->user('student');
        $this->actingAs($student)->get('/affiliate')->assertOk()
            ->assertSee('/register?ref='.$student->referral_code, false)
            ->assertSee('Saldo Poin');

        $this->actingAs($this->user('mentor'))->get('/affiliate')->assertForbidden();
    }

    public function test_points_discount_reduces_midtrans_gross_amount_and_deducts_balance(): void
    {
        $student = $this->user('student');
        app(PointService::class)->credit($student, 300, 'referral_bonus', 'seed');
        $enrollment = Enrollment::factory()->create([
            'student_id' => $student->id, 'course_id' => $this->paidCourse(100000)->id, 'payment_status' => 'pending',
        ]);

        $this->actingAs($student)->patch(route('student.checkout.points', $enrollment), ['points' => 200])
            ->assertRedirect(route('student.checkout', $enrollment));

        $enrollment->refresh();
        $this->assertSame(200, $enrollment->points_used);
        $this->assertSame(100, $student->fresh()->points_balance);
        $this->assertSame(80000, app(MidtransService::class)->grossAmount($enrollment));
        $this->assertDatabaseHas('point_histories', ['user_id' => $student->id, 'amount' => -200, 'type' => 'course_discount']);

        // Ubah ke 50: 200 dikembalikan lalu 50 dipakai.
        $this->patch(route('student.checkout.points', $enrollment), ['points' => 50]);
        $this->assertSame(250, $student->fresh()->points_balance);
        $this->assertSame(95000, app(MidtransService::class)->grossAmount($enrollment->fresh()));

        // Lepas.
        $this->patch(route('student.checkout.points', $enrollment), ['points' => 0]);
        $this->assertSame(300, $student->fresh()->points_balance);
        $this->assertSame(100000, app(MidtransService::class)->grossAmount($enrollment->fresh()));
    }

    public function test_points_cannot_exceed_balance_or_leave_less_than_minimum_payable(): void
    {
        $student = $this->user('student');
        app(PointService::class)->credit($student, 5000, 'referral_bonus', 'seed');
        $enrollment = Enrollment::factory()->create([
            'student_id' => $student->id, 'course_id' => $this->paidCourse(10000)->id, 'payment_status' => 'pending',
        ]);

        // 5000 poin = Rp500.000, tetapi harga hanya Rp10.000 dan sisa minimal Rp1.000 -> maksimum 90 poin.
        $this->actingAs($student)->patch(route('student.checkout.points', $enrollment), ['points' => 5000]);

        $this->assertSame(90, $enrollment->fresh()->points_used);
        $this->assertSame(4910, $student->fresh()->points_balance);
        $this->assertSame(1000, app(MidtransService::class)->grossAmount($enrollment->fresh()));
    }

    public function test_cannot_use_points_on_someone_elses_or_paid_enrollment(): void
    {
        $student = $this->user('student');
        $other = $this->user('student');
        app(PointService::class)->credit($student, 100, 'referral_bonus', 'seed');

        $theirs = Enrollment::factory()->create(['student_id' => $other->id, 'course_id' => $this->paidCourse()->id, 'payment_status' => 'pending']);
        $this->actingAs($student)->patch(route('student.checkout.points', $theirs), ['points' => 10])->assertForbidden();

        $paid = Enrollment::factory()->create(['student_id' => $student->id, 'course_id' => $this->paidCourse()->id, 'payment_status' => 'paid']);
        $this->patch(route('student.checkout.points', $paid), ['points' => 10])->assertSessionHasErrors('points');
        $this->assertSame(100, $student->fresh()->points_balance);
    }

    public function test_checkout_page_shows_points_card_and_discount(): void
    {
        config(['services.midtrans.server_key' => null, 'services.midtrans.client_key' => null]);
        $student = $this->user('student');
        app(PointService::class)->credit($student, 400, 'referral_bonus', 'seed');
        $enrollment = Enrollment::factory()->create(['student_id' => $student->id, 'course_id' => $this->paidCourse(100000)->id, 'payment_status' => 'pending']);

        $this->actingAs($student)->get(route('student.checkout', $enrollment))->assertOk()->assertSee('Pakai poin sebagai diskon');

        $this->patch(route('student.checkout.points', $enrollment), ['points' => 100]);
        $this->get(route('student.checkout', $enrollment))->assertOk()->assertSee('Diskon poin')->assertSee('90.000');
    }

    public function test_merchandise_redemption_deducts_points_and_stock(): void
    {
        $student = $this->user('student');
        app(PointService::class)->credit($student, 800, 'referral_bonus', 'seed');
        $item = Merchandise::factory()->create(['points_required' => 500, 'stock' => 2]);

        $this->actingAs($student)->post(route('student.merchandise.redeem', $item), ['shipping_address' => 'Jl. Merdeka No. 1, Pekanbaru 28293'])
            ->assertRedirect(route('student.merchandise.index'));

        $this->assertSame(300, $student->fresh()->points_balance);
        $this->assertSame(1, $item->fresh()->stock);
        $this->assertDatabaseHas('merchandise_redemptions', ['user_id' => $student->id, 'merchandise_id' => $item->id, 'status' => 'pending', 'points_spent' => 500]);
        $this->assertDatabaseHas('point_histories', ['user_id' => $student->id, 'amount' => -500, 'type' => 'merch_redeem']);

        // Saldo 300 tidak cukup untuk penukaran kedua.
        $this->post(route('student.merchandise.redeem', $item), ['shipping_address' => 'Jl. Merdeka No. 1, Pekanbaru 28293'])
            ->assertSessionHasErrors('redeem');
        $this->assertSame(1, $item->fresh()->stock);
    }

    public function test_cannot_redeem_out_of_stock_or_inactive_item(): void
    {
        $student = $this->user('student');
        app(PointService::class)->credit($student, 5000, 'referral_bonus', 'seed');
        $empty = Merchandise::factory()->create(['stock' => 0]);
        $off = Merchandise::factory()->create(['is_active' => false]);

        foreach ([$empty, $off] as $item) {
            $this->actingAs($student)->post(route('student.merchandise.redeem', $item), ['shipping_address' => 'Jl. Merdeka No. 1, Pekanbaru'])
                ->assertSessionHasErrors('redeem');
        }
        $this->assertSame(5000, $student->fresh()->points_balance);

        $this->post(route('student.merchandise.redeem', Merchandise::factory()->create()), ['shipping_address' => 'x'])
            ->assertSessionHasErrors('shipping_address');
    }

    public function test_merchandise_page_lists_active_items_only(): void
    {
        Merchandise::factory()->create(['name' => 'Kaos Crygle', 'is_active' => true]);
        Merchandise::factory()->create(['name' => 'Tumbler Rahasia', 'is_active' => false]);

        $this->actingAs($this->user('student'))->get('/affiliate/hadiah')->assertOk()
            ->assertSee('Kaos Crygle')->assertDontSee('Tumbler Rahasia');
    }

    public function test_admin_manages_merchandise_and_ships_redemptions(): void
    {
        $admin = $this->user('admin');

        foreach (['student', 'mentor'] as $role) {
            $this->actingAs($this->user($role))->get('/admin/merchandise')->assertForbidden();
            $this->post('/admin/merchandise', [])->assertForbidden();
        }

        $this->actingAs($admin);
        $this->post('/admin/merchandise', ['name' => 'Topi', 'points_required' => 300, 'stock' => 10, 'is_active' => 1])->assertRedirect();
        $item = Merchandise::where('name', 'Topi')->firstOrFail();

        $this->patch("/admin/merchandise/{$item->id}", ['name' => 'Topi Baru', 'points_required' => 350, 'stock' => 8, 'is_active' => 0]);
        $this->assertDatabaseHas('merchandises', ['id' => $item->id, 'name' => 'Topi Baru', 'points_required' => 350, 'is_active' => 0]);

        $this->get('/admin/merchandise')->assertOk()->assertSee('Topi Baru');

        // Penukaran + tandai dikirim.
        $student = $this->user('student');
        app(PointService::class)->credit($student, 1000, 'referral_bonus', 'seed');
        $item->refresh()->update(['is_active' => true]);
        $this->actingAs($student)->post(route('student.merchandise.redeem', $item), ['shipping_address' => 'Jl. Merdeka No. 1, Pekanbaru'])->assertSessionHasNoErrors();
        $redemption = \App\Models\MerchandiseRedemption::firstOrFail();

        $this->actingAs($admin)->get('/admin/penukaran')->assertOk()->assertSee('Jl. Merdeka');
        $this->patch("/admin/penukaran/{$redemption->id}/kirim")->assertRedirect();
        $this->assertSame('shipped', $redemption->fresh()->status);

        // Item yang pernah ditukar hanya dinonaktifkan, tidak dihapus.
        $this->delete("/admin/merchandise/{$item->id}");
        $this->assertDatabaseHas('merchandises', ['id' => $item->id, 'is_active' => 0]);
    }
}
