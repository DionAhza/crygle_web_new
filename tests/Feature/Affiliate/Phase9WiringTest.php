<?php

namespace Tests\Feature\Affiliate;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Memastikan fitur Fase 9 benar-benar tersambung ke menu dan halaman yang ada. */
class Phase9WiringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function user(string $role): User
    {
        return tap(User::factory()->create(), fn ($u) => $u->assignRole($role));
    }

    public function test_sidebar_links_to_chat_and_affiliate_for_student(): void
    {
        $this->actingAs($this->user('student'))->get(route('student.courses'))
            ->assertOk()
            ->assertSee(route('chat.index'), false)
            ->assertSee(route('student.affiliate'), false);
    }

    public function test_sidebar_links_for_mentor_and_admin(): void
    {
        $this->actingAs($this->user('mentor'))->get(route('mentor.dashboard'))
            ->assertOk()->assertSee(route('chat.index'), false);

        $this->actingAs($this->user('admin'))->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee(route('admin.merchandise.index'), false)
            ->assertSee(route('admin.redemptions.index'), false);
    }

    public function test_learn_page_has_chat_buttons_for_enrolled_student(): void
    {
        $mentor = $this->user('mentor');
        $student = $this->user('student');
        $course = Course::factory()->create(['mentor_id' => $mentor->id, 'price' => 0]);
        $module = Module::factory()->create(['course_id' => $course->id]);
        $lesson = Lesson::factory()->create(['module_id' => $module->id]);
        Enrollment::factory()->create(['student_id' => $student->id, 'course_id' => $course->id, 'payment_status' => 'paid']);

        $this->actingAs($student)->get(route('learn.show', [$course, $lesson]))
            ->assertOk()
            ->assertSee(route('chat.start.mentor', $mentor), false)
            ->assertSee(route('chat.start.course', $course), false);
    }

    public function test_referral_code_is_kept_through_google_signup_session(): void
    {
        $referrer = $this->user('student');

        $this->get('/login?ref='.$referrer->referral_code)->assertSessionHas('referral_code', $referrer->referral_code);
    }

    public function test_malformed_referral_code_is_not_stored(): void
    {
        $this->get('/register?ref=<script>')->assertSessionMissing('referral_code');
    }
}
