<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;

class ChatService
{
    /** Siswa boleh chat mentor bila sudah membayar/terdaftar di salah satu kelas mentor tersebut. */
    public function studentMayChatMentor(User $student, User $mentor): bool
    {
        return Enrollment::where('student_id', $student->id)
            ->where('payment_status', 'paid')
            ->whereHas('course', fn ($q) => $q->where('mentor_id', $mentor->id))
            ->exists();
    }

    public function mayJoinCourseGroup(User $user, Course $course): bool
    {
        if ($user->id === $course->mentor_id) {
            return true;
        }

        return Enrollment::where('student_id', $user->id)
            ->where('course_id', $course->id)
            ->where('payment_status', 'paid')
            ->exists();
    }

    /** Percakapan personal siswa–mentor (satu per pasangan). */
    public function personal(User $student, User $mentor): Conversation
    {
        $existing = Conversation::where('type', Conversation::PERSONAL)
            ->whereHas('participants', fn ($q) => $q->whereKey($student->id))
            ->whereHas('participants', fn ($q) => $q->whereKey($mentor->id))
            ->first();

        if ($existing) {
            return $existing;
        }

        $conversation = Conversation::create(['type' => Conversation::PERSONAL]);
        $conversation->participants()->attach([$student->id, $mentor->id]);

        return $conversation;
    }

    /** Grup kelas (satu per kelas); anggota otomatis ditambahkan saat dibuka. */
    public function courseGroup(Course $course, User $joining): Conversation
    {
        $conversation = Conversation::firstOrCreate(
            ['type' => Conversation::GROUP, 'course_id' => $course->id],
            ['name' => 'Grup: '.$course->title],
        );

        $conversation->participants()->syncWithoutDetaching([$course->mentor_id, $joining->id]);

        return $conversation;
    }
}
