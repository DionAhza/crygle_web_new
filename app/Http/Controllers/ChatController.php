<?php

namespace App\Http\Controllers;

use App\Events\MessageSent;
use App\Models\Conversation;
use App\Models\Course;
use App\Models\Message;
use App\Models\User;
use App\Services\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ChatController extends Controller
{
    public function __construct(private ChatService $chat) {}

    /** Daftar percakapan + (opsional) percakapan terbuka. */
    public function index(Request $request, ?Conversation $conversation = null): View
    {
        $user = $request->user();

        if ($conversation) {
            abort_unless($conversation->hasParticipant($user), 403);
        }

        $conversations = $user->conversations()
            ->with(['participants:id,name,avatar_url', 'latestMessage'])
            ->get()
            ->sortByDesc(fn (Conversation $c) => $c->latestMessage?->id ?? 0)
            ->values();

        $messages = collect();
        if ($conversation) {
            $conversation->load('participants:id,name,avatar_url', 'course:id,title');
            $messages = $conversation->messages()->with('sender:id,name,avatar_url')
                ->orderByDesc('id')->limit(100)->get()->reverse()->values();
            $user->conversations()->updateExistingPivot($conversation->id, ['last_read_at' => now()]);
        }

        return view('chat.index', [
            'conversations' => $conversations,
            'conversation' => $conversation,
            'messages' => $messages->map(fn (Message $m) => $m->toChatArray($user))->all(),
            'contacts' => $this->contacts($user),
        ]);
    }

    /** Mulai/lanjutkan chat personal dengan mentor (siswa → mentor). */
    public function startPersonal(Request $request, User $mentor): RedirectResponse
    {
        $user = $request->user();
        abort_unless($mentor->hasRole('mentor'), 404);
        abort_unless($this->chat->studentMayChatMentor($user, $mentor), 403);

        return redirect()->route('chat.show', $this->chat->personal($user, $mentor));
    }

    /** Mentor membalas siswa: mulai chat personal bila siswa memang pernah mendaftar di kelasnya. */
    public function startWithStudent(Request $request, User $student): RedirectResponse
    {
        $mentor = $request->user();
        abort_unless($mentor->hasRole('mentor') && $student->hasRole('student'), 403);
        abort_unless($this->chat->studentMayChatMentor($student, $mentor), 403);

        return redirect()->route('chat.show', $this->chat->personal($student, $mentor));
    }

    public function openCourseGroup(Request $request, Course $course): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->chat->mayJoinCourseGroup($user, $course), 403);

        return redirect()->route('chat.show', $this->chat->courseGroup($course, $user));
    }

    public function send(Request $request, Conversation $conversation): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        abort_unless($conversation->hasParticipant($user), 403);

        $data = $request->validate([
            'message' => ['nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'file', 'max:'.config('crygle.chat_max_kb'), 'mimes:jpg,jpeg,png,gif,webp,pdf,zip,txt,doc,docx,xls,xlsx,ppt,pptx'],
        ], [
            'message.max' => 'Pesan maksimal 2000 karakter.',
            'attachment.max' => 'Lampiran terlalu besar.',
            'attachment.mimes' => 'Jenis lampiran tidak didukung.',
        ]);

        $text = trim((string) ($data['message'] ?? ''));
        $file = $request->file('attachment');
        if ($text === '' && ! $file) {
            return $this->fail($request, 'Tulis pesan atau pilih lampiran.');
        }

        $path = $name = null;
        if ($file) {
            $name = mb_substr($file->getClientOriginalName(), 0, 150);
            $path = $file->store('chat/'.$conversation->id, config('crygle.chat_disk'));
        }

        $message = $conversation->messages()->create([
            'sender_id' => $user->id,
            'message' => $text !== '' ? $text : null,
            'attachment_url' => $path,
            'attachment_name' => $name,
        ]);
        $conversation->touch();
        $user->conversations()->updateExistingPivot($conversation->id, ['last_read_at' => now()]);

        // Siaran real-time (Reverb). Bila server WebSocket mati, pesan tetap tersimpan dan terkirim lewat polling.
        try {
            broadcast(new MessageSent($message))->toOthers();
        } catch (Throwable $e) {
            report($e);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => $message->toChatArray($user)], 201);
        }

        return redirect()->route('chat.show', $conversation);
    }

    /** Polling: pesan baru setelah id tertentu. */
    public function messages(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        abort_unless($conversation->hasParticipant($user), 403);

        $after = (int) $request->query('after', 0);
        $messages = $conversation->messages()->with('sender:id,name,avatar_url')
            ->where('id', '>', $after)->orderBy('id')->limit(100)->get();

        if ($messages->isNotEmpty()) {
            $user->conversations()->updateExistingPivot($conversation->id, ['last_read_at' => now()]);
        }

        return response()->json([
            'messages' => $messages->map(fn (Message $m) => $m->toChatArray($user))->all(),
        ]);
    }

    public function attachment(Request $request, Message $message): StreamedResponse
    {
        abort_unless($message->conversation->hasParticipant($request->user()), 403);
        abort_unless($message->attachment_url, 404);

        $disk = Storage::disk(config('crygle.chat_disk'));
        abort_unless($disk->exists($message->attachment_url), 404);

        return $disk->download($message->attachment_url, $message->attachment_name ?: basename($message->attachment_url));
    }

    private function fail(Request $request, string $message): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'errors' => ['message' => [$message]]], 422);
        }

        return back()->withErrors(['message' => $message]);
    }

    /** Kontak yang bisa dimulai chat-nya: mentor kelas siswa / siswa mentor / grup kelas. */
    private function contacts(User $user): array
    {
        if ($user->hasRole('student')) {
            $courses = $user->enrolledCourses()->wherePivot('payment_status', 'paid')
                ->with('mentor:id,name')->get();

            return [
                'mentors' => $courses->pluck('mentor')->filter()->unique('id')->values(),
                'courses' => $courses,
                'students' => collect(),
            ];
        }

        if ($user->hasRole('mentor')) {
            $courses = $user->courses()->get(['id', 'title', 'slug']);
            $students = User::whereHas('enrollments', fn ($q) => $q->where('payment_status', 'paid')
                ->whereIn('course_id', $courses->pluck('id')))->get(['id', 'name']);

            return ['mentors' => collect(), 'courses' => $courses, 'students' => $students];
        }

        return ['mentors' => collect(), 'courses' => collect(), 'students' => collect()];
    }
}
