<?php

namespace Database\Seeders;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\MentorType;
use App\Models\Module;
use App\Models\Submission;
use App\Models\User;
use App\Services\CourseProgressService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Membuat Roles dan Permissions
        $this->call(RolesAndPermissionsSeeder::class);

        // Helper untuk membuat akun demo tanpa Faker
        $createDemoUser = function (array $attributes): User {
            $user = User::where('email', $attributes['email'])->first();

            if (!$user) {
                $user = new User();
            }

            $user->forceFill(array_merge([
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
                'remember_token' => Str::random(10),
            ], $attributes));

            $user->save();

            return $user;
        };

        // 2. Membuat akun Admin
        $admin = $createDemoUser([
            'name' => 'Admin Crygle',
            'email' => 'admin@crygle.test',
        ]);

        $admin->assignRole('admin');

        // 3. Membuat tipe mentor
        $types = collect(['3D', 'UI/UX', 'Web Development'])
            ->mapWithKeys(function ($name) {
                $slug = MentorType::uniqueSlug($name);

                $type = MentorType::firstOrCreate(
                    ['slug' => $slug],
                    ['name' => $name]
                );

                return [$name => $type];
            });

        // 4. Membuat akun Mentor
        $mentor = $createDemoUser([
            'name' => 'Mentor Crygle',
            'email' => 'mentor@crygle.test',
            'mentor_type_id' => $types['Web Development']->id,
        ]);

        $mentor->assignRole('mentor');

        // 5. Membuat akun Siswa
        $student = $createDemoUser([
            'name' => 'Siswa Demo',
            'email' => 'student@crygle.test',
        ]);

        $student->assignRole('student');

        // 6. Data kursus dummy
        $catalog = [
            [
                'Dasar Pemrograman Web dengan Laravel',
                'basic',
                0,
                [
                    'Pengenalan Laravel' => [
                        'Apa itu Laravel?',
                        'Instalasi dan Struktur Proyek',
                        'Routing Dasar',
                    ],
                    'Blade dan Database' => [
                        'Blade Template',
                        'Migration dan Eloquent',
                        'CRUD Sederhana',
                    ],
                ],
            ],
            [
                'Membangun REST API dengan Laravel',
                'intermediate',
                199000,
                [
                    'Fondasi API' => [
                        'Konsep REST',
                        'API Resource',
                        'Autentikasi Sanctum',
                    ],
                    'API Produksi' => [
                        'Validasi dan Error Handling',
                        'Testing API',
                        'Deployment',
                    ],
                ],
            ],
        ];

        // 7. Membuat kursus, modul, materi, dan tugas
        foreach ($catalog as [$title, $level, $price, $modules]) {

            $course = Course::create([
                'mentor_id' => $mentor->id,
                'title' => $title,
                'slug' => Str::slug($title),
                'description' => "Kelas {$title} untuk pelajar vokasi dan pemula yang ingin belajar secara bertahap.",
                'price' => $price,
                'level' => $level,
                'is_published' => true,
            ]);

            $moduleOrder = 1;

            foreach ($modules as $moduleTitle => $lessons) {

                $module = Module::create([
                    'course_id' => $course->id,
                    'title' => $moduleTitle,
                    'sort_order' => $moduleOrder++,
                ]);

                $lessonOrder = 1;

                foreach ($lessons as $lessonTitle) {

                    $lesson = Lesson::create([
                        'module_id' => $module->id,
                        'title' => $lessonTitle,
                        'slug' => Str::slug($lessonTitle),
                        'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                        'duration_seconds' => 600,
                        'content_text' => "## {$lessonTitle}\n\nMateri bacaan untuk **{$lessonTitle}**.",
                        'sort_order' => $lessonOrder,
                        'is_free_preview' => $moduleOrder === 2 && $lessonOrder === 1,
                    ]);

                    // Membuat tugas pada materi terakhir setiap modul
                    if ($lessonOrder === count($lessons)) {

                        Assignment::create([
                            'lesson_id' => $lesson->id,
                            'title' => "Tugas: {$lessonTitle}",
                            'instructions' => 'Kumpulkan tautan repository GitHub hasil pengerjaanmu.',
                            'submission_type' => 'repo_link',
                            'passing_score' => config('crygle.default_passing_score'),
                        ]);
                    }

                    $lessonOrder++;
                }
            }
        }

        // 8. Enrollment siswa pada kursus gratis
        $demoCourse = Course::where(
            'slug',
            Str::slug($catalog[0][0])
        )->firstOrFail();

        $enrollment = Enrollment::firstOrCreate(
            [
                'student_id' => $student->id,
                'course_id' => $demoCourse->id,
            ],
            [
                'payment_status' => 'paid',
            ]
        );

        // 9. Membuat progress pembelajaran siswa
        $progress = app(CourseProgressService::class);

        $lessons = $progress->orderedLessons($demoCourse);

        foreach ($lessons->take(2) as $lesson) {
            $progress->markCompleted(
                $student,
                $lesson,
                $enrollment
            );
        }

        // 10. Membuat submission tugas demo
        $thirdLesson = $lessons->get(2);

        if ($thirdLesson && $thirdLesson->assignment) {

            Submission::firstOrCreate(
                [
                    'assignment_id' => $thirdLesson->assignment->id,
                    'student_id' => $student->id,
                ],
                [
                    'attachment_url' => 'https://github.com/siswa-demo/laravel-routing',
                    'student_note' => 'Ini hasil latihan routing saya, mohon dicek ya Kak.',
                    'status' => 'pending',
                ]
            );
        }
    }
}
