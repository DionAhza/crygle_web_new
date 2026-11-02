<?php

namespace Tests\Feature\Chat;

use App\Models\Conversation;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use RefreshDatabase;

    private User $mentor;

    private User $student;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Storage::fake('local');

        $this->mentor = tap(User::factory()->create(), fn ($u) => $u->assignRole('mentor'));
        $this->student = tap(User::factory()->create(), fn ($u) => $u->assignRole('student'));
        $this->course = Course::factory()->create(['mentor_id' => $this->mentor->id, 'price' => 100000]);
    }

    private function enroll(User $student, string $status = 'paid'): void
    {
        Enrollment::factory()->create(['student_id' => $student->id, 'course_id' => $this->course->id, 'payment_status' => $status]);
    }

    public function test_guest_and_admin_cannot_use_chat(): void
    {
        $this->get('/chat')->assertRedirect('/login');

        $admin = tap(User::factory()->create(), fn ($u) => $u->assignRole('admin'));
        $this->actingAs($admin)->get('/chat')->assertForbidden();
    }

    public function test_paid_student_can_start_personal_chat_and_it_is_reused(): void
    {
        $this->enroll($this->student);

        $this->actingAs($this->student)->post(route('chat.start.mentor', $this->mentor))->assertRedirect();
        $this->post(route('chat.start.mentor', $this->mentor));

        $this->assertSame(1, Conversation::where('type', 'personal')->count());
        $conversation = Conversation::first();
        $this->assertTrue($conversation->hasParticipant($this->student));
        $this->assertTrue($conversation->hasParticipant($this->mentor));
    }

    public function test_unpaid_or_unrelated_student_cannot_chat_mentor(): void
    {
        $this->enroll($this->student, 'pending');
        $this->actingAs($this->student)->post(route('chat.start.mentor', $this->mentor))->assertForbidden();

        $stranger = tap(User::factory()->create(), fn ($u) => $u->assignRole('student'));
        $this->actingAs($stranger)->post(route('chat.start.mentor', $this->mentor))->assertForbidden();
        $this->assertSame(0, Conversation::count());
    }

    public function test_messages_are_sent_polled_and_visible_to_participants_only(): void
    {
        $this->enroll($this->student);
        $conversation = (new \App\Services\ChatService)->personal($this->student, $this->mentor);

        $this->actingAs($this->student)
            ->postJson(route('chat.send', $conversation), ['message' => 'Halo kak, mau tanya <b>tugas</b>'])
            ->assertCreated()
            ->assertJsonPath('message.mine', true);

        // Mentor melihat lewat polling dan halaman.
        $this->actingAs($this->mentor)
            ->getJson(route('chat.messages', $conversation).'?after=0')
            ->assertOk()->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.message', 'Halo kak, mau tanya <b>tugas</b>')
            ->assertJsonPath('messages.0.mine', false);
        $this->get(route('chat.show', $conversation))->assertOk()->assertSee($this->student->name);

        // Setelah id terakhir tidak ada pesan baru.
        $last = $conversation->messages()->max('id');
        $this->getJson(route('chat.messages', $conversation).'?after='.$last)->assertJsonCount(0, 'messages');

        // Orang lain ditolak di semua jalur.
        $outsider = tap(User::factory()->create(), fn ($u) => $u->assignRole('student'));
        $this->actingAs($outsider);
        $this->get(route('chat.show', $conversation))->assertForbidden();
        $this->getJson(route('chat.messages', $conversation))->assertForbidden();
        $this->postJson(route('chat.send', $conversation), ['message' => 'nyelonong'])->assertForbidden();
        $this->assertSame(1, $conversation->messages()->count());
    }

    public function test_empty_message_is_rejected_and_message_is_broadcast(): void
    {
        $this->enroll($this->student);
        $conversation = (new \App\Services\ChatService)->personal($this->student, $this->mentor);

        $this->actingAs($this->student)->postJson(route('chat.send', $conversation), ['message' => '   '])->assertStatus(422);

        Event::fake([\App\Events\MessageSent::class]);
        $this->postJson(route('chat.send', $conversation), ['message' => 'tes'])->assertCreated();
        Event::assertDispatched(\App\Events\MessageSent::class);
    }

    public function test_attachment_upload_and_protected_download(): void
    {
        $this->enroll($this->student);
        $conversation = (new \App\Services\ChatService)->personal($this->student, $this->mentor);

        $this->actingAs($this->student)->postJson(route('chat.send', $conversation), [
            'attachment' => UploadedFile::fake()->create('laporan.pdf', 100, 'application/pdf'),
        ])->assertCreated();

        $message = $conversation->messages()->first();
        Storage::disk('local')->assertExists($message->attachment_url);

        $this->get(route('chat.attachment', $message))->assertOk();
        $this->actingAs($this->mentor)->get(route('chat.attachment', $message))->assertOk();

        $outsider = tap(User::factory()->create(), fn ($u) => $u->assignRole('student'));
        $this->actingAs($outsider)->get(route('chat.attachment', $message))->assertForbidden();

        // Jenis berkas berbahaya ditolak.
        $this->actingAs($this->student)->postJson(route('chat.send', $conversation), [
            'attachment' => UploadedFile::fake()->create('shell.php', 1),
        ])->assertStatus(422);
    }

    public function test_course_group_includes_mentor_and_paid_students_only(): void
    {
        $this->enroll($this->student);
        $pending = tap(User::factory()->create(), fn ($u) => $u->assignRole('student'));
        Enrollment::factory()->create(['student_id' => $pending->id, 'course_id' => $this->course->id, 'payment_status' => 'pending']);

        $this->actingAs($pending)->post(route('chat.start.course', $this->course))->assertForbidden();

        $this->actingAs($this->student)->post(route('chat.start.course', $this->course))->assertRedirect();
        $group = Conversation::where('type', 'group')->first();
        $this->assertSame($this->course->id, $group->course_id);
        $this->assertTrue($group->hasParticipant($this->mentor));
        $this->assertTrue($group->hasParticipant($this->student));
        $this->assertFalse($group->hasParticipant($pending));

        $this->actingAs($this->mentor)->post(route('chat.start.course', $this->course))->assertRedirect(route('chat.show', $group));
        $this->assertSame(1, Conversation::where('type', 'group')->count());
    }

    public function test_mentor_can_start_chat_with_own_paid_student(): void
    {
        $this->enroll($this->student);

        $this->actingAs($this->mentor)->post(route('chat.start.student', $this->student))->assertRedirect();
        $this->assertSame(1, Conversation::where('type', 'personal')->count());

        $other = tap(User::factory()->create(), fn ($u) => $u->assignRole('student'));
        $this->post(route('chat.start.student', $other))->assertForbidden();
    }

    public function test_chat_index_renders_for_student_and_mentor(): void
    {
        $this->enroll($this->student);
        $this->actingAs($this->student)->get('/chat')->assertOk()->assertSee('Mentor '.$this->mentor->name);
        $this->actingAs($this->mentor)->get('/chat')->assertOk()->assertSee($this->student->name);
    }
}
