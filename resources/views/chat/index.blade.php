@php
    $me = auth()->user();
    $isMentor = $me->hasRole('mentor');
    $initial = fn ($name) => \Illuminate\Support\Str::of($name)->substr(0, 1)->upper();
@endphp
<x-panel-layout :title="$conversation ? $conversation->titleFor($me) : 'Chat'" heading="Chat" :subtitle="$isMentor ? 'Berkomunikasi dengan siswa dan grup kelas Anda.' : 'Tanya mentor langsung atau diskusi di grup kelas.'" width="max-w-6xl">
    <x-flash />

    <div class="grid gap-5 lg:grid-cols-[320px_1fr]">
        {{-- ============ Kolom kiri: daftar percakapan ============ --}}
        <x-card padding="p-0" class="{{ $conversation ? 'hidden lg:block' : '' }} overflow-hidden">
            <div class="border-b border-slate-100 px-5 py-4">
                <h2 class="text-sm font-bold text-slate-800">Percakapan</h2>
            </div>

            @forelse ($conversations as $c)
                @php $active = $conversation && $conversation->id === $c->id; @endphp
                <a href="{{ route('chat.show', $c) }}"
                   class="flex items-center gap-3 border-b border-slate-50 px-5 py-3.5 transition last:border-0 {{ $active ? 'bg-brand-50' : 'hover:bg-slate-50' }}">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full {{ $c->isGroup() ? 'bg-amber-100 text-amber-700' : 'bg-brand text-white' }} text-sm font-bold">
                        {{ $c->isGroup() ? 'G' : $initial($c->titleFor($me)) }}
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-2">
                            <span class="truncate text-sm font-semibold text-slate-800">{{ $c->titleFor($me) }}</span>
                            @if ($c->latestMessage)
                                <span class="shrink-0 text-[10px] text-slate-400">{{ $c->latestMessage->created_at->timezone('Asia/Jakarta')->format('H:i') }}</span>
                            @endif
                        </div>
                        <div class="truncate text-xs text-slate-500">
                            @if ($c->latestMessage)
                                {{ $c->latestMessage->message ?? '📎 '.$c->latestMessage->attachment_name }}
                            @else
                                Belum ada pesan
                            @endif
                        </div>
                    </div>
                </a>
            @empty
                <x-empty-state title="Belum ada percakapan" description="Mulai chat dari daftar di bawah."
                               icon="M8 10h8M8 14h5m-9 6l3-3h11a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v14z" class="!py-8" />
            @endforelse

            {{-- Mulai chat baru --}}
            @if ($contacts['mentors']->isNotEmpty() || $contacts['courses']->isNotEmpty() || $contacts['students']->isNotEmpty())
                <div class="border-t border-slate-100 bg-slate-50/60 px-5 py-4">
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Mulai chat baru</p>
                    <div class="mt-3 space-y-2">
                        @foreach ($contacts['mentors'] as $m)
                            <form method="POST" action="{{ route('chat.start.mentor', $m) }}">@csrf
                                <button class="flex w-full items-center gap-2 rounded-xl bg-white px-3 py-2 text-start text-xs font-semibold text-slate-700 shadow-sm hover:text-brand">
                                    <span class="flex h-7 w-7 items-center justify-center rounded-full bg-brand text-[11px] text-white">{{ $initial($m->name) }}</span>
                                    <span class="truncate">Mentor {{ $m->name }}</span>
                                </button>
                            </form>
                        @endforeach
                        @foreach ($contacts['students'] as $st)
                            <form method="POST" action="{{ route('chat.start.student', $st) }}">@csrf
                                <button class="flex w-full items-center gap-2 rounded-xl bg-white px-3 py-2 text-start text-xs font-semibold text-slate-700 shadow-sm hover:text-brand">
                                    <span class="flex h-7 w-7 items-center justify-center rounded-full bg-brand text-[11px] text-white">{{ $initial($st->name) }}</span>
                                    <span class="truncate">{{ $st->name }}</span>
                                </button>
                            </form>
                        @endforeach
                        @foreach ($contacts['courses'] as $course)
                            <form method="POST" action="{{ route('chat.start.course', $course) }}">@csrf
                                <button class="flex w-full items-center gap-2 rounded-xl bg-white px-3 py-2 text-start text-xs font-semibold text-slate-700 shadow-sm hover:text-brand">
                                    <span class="flex h-7 w-7 items-center justify-center rounded-full bg-amber-100 text-[11px] text-amber-700">G</span>
                                    <span class="truncate">Grup {{ $course->title }}</span>
                                </button>
                            </form>
                        @endforeach
                    </div>
                </div>
            @elseif (! $isMentor)
                <p class="border-t border-slate-100 px-5 py-4 text-xs text-slate-500">Chat dengan mentor terbuka setelah Anda terdaftar di sebuah kelas.</p>
            @endif
        </x-card>

        {{-- ============ Kolom kanan: percakapan ============ --}}
        @if ($conversation)
            <x-card padding="p-0" class="flex h-[calc(100vh-190px)] min-h-[460px] flex-col overflow-hidden"
                    x-data="chatRoom(window.__chat)">
                <div class="flex items-center gap-3 border-b border-slate-100 px-5 py-4">
                    <a href="{{ route('chat.index') }}" class="rounded-lg p-1 text-slate-500 hover:bg-slate-100 lg:hidden" aria-label="Kembali">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                    </a>
                    <span class="flex h-10 w-10 items-center justify-center rounded-full {{ $conversation->isGroup() ? 'bg-amber-100 text-amber-700' : 'bg-brand text-white' }} text-sm font-bold">
                        {{ $conversation->isGroup() ? 'G' : $initial($conversation->titleFor($me)) }}
                    </span>
                    <div class="min-w-0">
                        <div class="truncate text-sm font-bold text-slate-800">{{ $conversation->titleFor($me) }}</div>
                        <div class="truncate text-[11px] text-slate-500">
                            {{ $conversation->isGroup() ? $conversation->participants->count().' anggota' : 'Percakapan pribadi' }}
                        </div>
                    </div>
                    <span class="ms-auto flex items-center gap-1.5 text-[10px] font-semibold" :class="live ? 'text-emerald-600' : 'text-slate-400'">
                        <span class="h-2 w-2 rounded-full" :class="live ? 'bg-emerald-500' : 'bg-slate-300'"></span>
                        <span x-text="live ? 'Real-time' : 'Memperbarui…'"></span>
                    </span>
                </div>

                <div x-ref="box" class="flex-1 space-y-3 overflow-y-auto bg-[#f5f9ff] px-5 py-5">
                    <template x-if="messages.length === 0">
                        <p class="py-10 text-center text-sm text-slate-400">Belum ada pesan. Mulai percakapan!</p>
                    </template>
                    <template x-for="m in messages" :key="m.id">
                        <div class="flex" :class="m.sender_id === me ? 'justify-end' : 'justify-start'">
                            <div class="max-w-[80%] rounded-2xl px-4 py-2.5 text-sm shadow-sm"
                                 :class="m.sender_id === me ? 'rounded-br-md bg-brand text-white' : 'rounded-bl-md bg-white text-slate-700'">
                                <p x-show="m.sender_id !== me" class="mb-0.5 text-[11px] font-bold text-brand" x-text="m.sender_name"></p>
                                <p x-show="m.message" class="whitespace-pre-wrap break-words" x-text="m.message"></p>
                                <a x-show="m.attachment_url" :href="m.attachment_url"
                                   class="mt-1 inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-xs font-semibold underline"
                                   :class="m.sender_id === me ? 'bg-white/15' : 'bg-brand-50 text-brand'">
                                    📎 <span x-text="m.attachment_name"></span>
                                </a>
                                <p class="mt-1 text-end text-[10px] opacity-60" x-text="m.time"></p>
                            </div>
                        </div>
                    </template>
                </div>

                <form @submit.prevent="send" class="border-t border-slate-100 bg-white p-3">
                    <p x-show="error" x-text="error" class="mb-2 px-2 text-xs text-rose-600"></p>
                    <div x-show="file" class="mb-2 flex items-center gap-2 px-2 text-xs text-slate-600">
                        📎 <span x-text="file ? file.name : ''" class="truncate"></span>
                        <button type="button" @click="file = null; $refs.file.value = ''" class="text-rose-500">hapus</button>
                    </div>
                    <div class="flex items-end gap-2">
                        <label class="flex h-11 w-11 shrink-0 cursor-pointer items-center justify-center rounded-full bg-slate-100 text-slate-500 hover:text-brand" title="Lampirkan berkas">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M21 12.8l-8.6 8.6a5 5 0 01-7.1-7.1l9.2-9.2a3.3 3.3 0 014.7 4.7l-9.2 9.2a1.7 1.7 0 01-2.4-2.4l8.5-8.5"/></svg>
                            <input type="file" x-ref="file" class="hidden" @change="file = $event.target.files[0] || null">
                        </label>
                        <textarea x-model="text" x-ref="input" rows="1" maxlength="2000" placeholder="Tulis pesan…"
                                  @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); send(); }"
                                  class="max-h-32 min-h-[44px] flex-1 resize-none rounded-2xl border border-slate-200 px-4 py-2.5 text-sm focus:border-brand focus:ring-brand"></textarea>
                        <button type="submit" :disabled="sending"
                                class="flex h-11 shrink-0 items-center justify-center rounded-full bg-brand px-6 text-sm font-semibold text-white shadow-md shadow-brand/30 hover:bg-brand-dark disabled:opacity-50">Kirim</button>
                    </div>
                </form>
            </x-card>
        @else
            <x-card padding="p-0" class="hidden lg:block">
                <x-empty-state title="Pilih percakapan" description="Pilih percakapan di kiri atau mulai chat baru dengan mentor atau grup kelas."
                               icon="M8 10h8M8 14h5m-9 6l3-3h11a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v14z" class="!py-24" />
            </x-card>
        @endif
    </div>

    @if ($conversation)
        <script>
            window.__chat = @js([
                'id' => $conversation->id,
                'me' => $me->id,
                'initial' => $messages,
                'pollUrl' => route('chat.messages', $conversation),
                'sendUrl' => route('chat.send', $conversation),
            ]);
            document.addEventListener('alpine:init', () => {
                Alpine.data('chatRoom', (cfg) => ({
                    me: cfg.me,
                    messages: cfg.initial,
                    text: '',
                    file: null,
                    error: '',
                    sending: false,
                    live: false,
                    init() {
                        this.scroll();
                        // Real-time via Laravel Echo (Reverb) bila dikonfigurasi; polling tetap berjalan sebagai cadangan.
                        window.Echo ? this.listen() : window.addEventListener('echo:ready', () => this.listen(), { once: true });
                        setInterval(() => this.poll(), this.live ? 15000 : 4000);
                    },
                    listen() {
                        window.Echo.private('conversation.' + cfg.id).listen('.message.sent', (m) => this.push(m));
                        this.live = true;
                    },
                    lastId() { return this.messages.length ? this.messages[this.messages.length - 1].id : 0; },
                    push(m) {
                        if (this.messages.some(x => x.id === m.id)) return;
                        this.messages.push(m);
                        this.scroll();
                    },
                    async poll() {
                        try {
                            const r = await fetch(cfg.pollUrl + '?after=' + this.lastId(), { headers: { Accept: 'application/json' } });
                            if (!r.ok) return;
                            (await r.json()).messages.forEach(m => this.push(m));
                        } catch (e) {}
                    },
                    async send() {
                        if (this.sending || (!this.text.trim() && !this.file)) return;
                        this.sending = true; this.error = '';
                        const fd = new FormData();
                        fd.append('message', this.text);
                        if (this.file) fd.append('attachment', this.file);
                        try {
                            const r = await fetch(cfg.sendUrl, {
                                method: 'POST',
                                headers: {
                                    Accept: 'application/json',
                                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                                    ...(window.Echo && window.Echo.socketId() ? { 'X-Socket-Id': window.Echo.socketId() } : {}),
                                },
                                body: fd,
                            });
                            const data = await r.json();
                            if (!r.ok) {
                                this.error = (data.errors && Object.values(data.errors)[0][0]) || data.message || 'Gagal mengirim pesan.';
                            } else {
                                this.push(data.message);
                                this.text = ''; this.file = null; this.$refs.file.value = '';
                            }
                        } catch (e) {
                            this.error = 'Gagal mengirim pesan. Periksa koneksi Anda.';
                        }
                        this.sending = false;
                        this.$nextTick(() => this.$refs.input.focus());
                    },
                    scroll() { this.$nextTick(() => { this.$refs.box.scrollTop = this.$refs.box.scrollHeight; }); },
                }));
            });
        </script>
    @endif
</x-panel-layout>
