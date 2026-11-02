@use('App\Support\Format')
<x-panel-layout title="Affiliate" heading="Affiliate" subtitle="Ajak teman belajar di Crygle Academy, dapatkan poin, lalu tukar dengan diskon atau merchandise." width="max-w-5xl">
    <x-slot name="actions">
        <x-btn :href="route('student.merchandise.index')">Tukar Poin</x-btn>
    </x-slot>

    <x-flash />

    <div class="grid gap-4 sm:grid-cols-3">
        <x-stat label="Saldo Poin" :value="number_format($user->points_balance, 0, ',', '.')" tone="amber"
                icon="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
        <x-stat label="Teman Diajak" :value="$referrals->count()" tone="violet"
                icon="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
        <x-stat label="Berhasil Membeli" :value="$referrals->where('status', 'successful')->count()" tone="green"
                icon="M5 13l4 4L19 7" />
    </div>

    {{-- Tautan referral --}}
    <x-card class="mt-6" x-data="{ copied: false }">
        <h2 class="text-sm font-bold text-slate-800">Tautan Referral Anda</h2>
        <p class="mt-1 text-xs text-slate-500">
            Anda mendapat <strong class="text-brand">{{ number_format($bonus, 0, ',', '.') }} poin</strong>
            (setara {{ Format::rupiah($bonus * $pointValue) }}) setiap teman yang mendaftar lewat tautan ini lalu membayar kelas berbayar pertamanya.
        </p>
        <div class="mt-4 flex flex-col gap-3 sm:flex-row">
            <input id="ref-link" type="text" readonly value="{{ $link }}" onclick="this.select()"
                   class="h-11 flex-1 rounded-xl border border-slate-200 bg-slate-50 px-4 text-sm text-slate-700 focus:border-brand focus:ring-brand">
            <x-btn type="button" @click="navigator.clipboard.writeText(document.getElementById('ref-link').value).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                <span x-text="copied ? 'Tersalin ✓' : 'Salin Tautan'"></span>
            </x-btn>
        </div>
        <p class="mt-3 text-xs text-slate-500">Kode referral: <span class="rounded-md bg-brand-50 px-2 py-0.5 font-mono font-bold tracking-wider text-brand">{{ $user->referral_code }}</span></p>
    </x-card>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        {{-- Teman yang diajak --}}
        <x-card padding="p-0" class="overflow-hidden">
            <div class="border-b border-slate-100 px-6 py-4"><h2 class="text-sm font-bold text-slate-800">Teman yang Diajak</h2></div>
            @forelse ($referrals as $r)
                <div class="flex items-center justify-between gap-3 border-b border-slate-50 px-6 py-3.5 last:border-0">
                    <div class="min-w-0">
                        <div class="truncate text-sm font-semibold text-slate-800">{{ $r->referred->name }}</div>
                        <div class="text-[11px] text-slate-500">Bergabung {{ $r->created_at->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y') }}</div>
                    </div>
                    @if ($r->isSuccessful())
                        <x-badge tone="green">+{{ number_format($r->points_awarded, 0, ',', '.') }} poin</x-badge>
                    @else
                        <x-badge tone="amber">Menunggu pembelian</x-badge>
                    @endif
                </div>
            @empty
                <x-empty-state title="Belum ada teman yang diajak" description="Bagikan tautan referral Anda untuk mulai mengumpulkan poin." class="!py-10" />
            @endforelse
        </x-card>

        {{-- Riwayat poin --}}
        <x-card padding="p-0" class="overflow-hidden">
            <div class="border-b border-slate-100 px-6 py-4"><h2 class="text-sm font-bold text-slate-800">Riwayat Poin</h2></div>
            @forelse ($histories as $h)
                <div class="flex items-center justify-between gap-3 border-b border-slate-50 px-6 py-3.5 last:border-0">
                    <div class="min-w-0">
                        <div class="truncate text-sm text-slate-700">{{ $h->description }}</div>
                        <div class="text-[11px] text-slate-400">{{ $h->created_at->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y, H:i') }}</div>
                    </div>
                    <span class="shrink-0 text-sm font-bold {{ $h->amount >= 0 ? 'text-emerald-600' : 'text-rose-600' }}">
                        {{ $h->amount >= 0 ? '+' : '' }}{{ number_format($h->amount, 0, ',', '.') }}
                    </span>
                </div>
            @empty
                <x-empty-state title="Belum ada riwayat poin" class="!py-10" />
            @endforelse
        </x-card>
    </div>
</x-panel-layout>
