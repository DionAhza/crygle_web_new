<x-panel-layout title="Penukaran Merchandise" heading="Penukaran Merchandise" subtitle="Kirim hadiah ke siswa, lalu tandai sebagai terkirim."
                width="max-w-5xl" :back="['href' => route('admin.merchandise.index'), 'label' => 'Merchandise']">
    <x-flash />

    <x-card padding="p-0" class="overflow-hidden">
        @forelse ($redemptions as $r)
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-50 px-6 py-4 last:border-0">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-semibold text-slate-800">{{ $r->merchandise->name }}</span>
                        <x-badge :tone="$r->status === 'shipped' ? 'green' : 'amber'">{{ $r->status === 'shipped' ? 'Sudah dikirim' : 'Perlu dikirim' }}</x-badge>
                    </div>
                    <div class="mt-0.5 text-xs text-slate-500">{{ $r->user->name }} · {{ $r->user->email }} · {{ number_format($r->points_spent, 0, ',', '.') }} poin</div>
                    <p class="mt-2 whitespace-pre-line rounded-xl bg-slate-50 px-3 py-2 text-xs text-slate-600">{{ $r->shipping_address }}</p>
                </div>
                @if ($r->status === 'pending')
                    <form method="POST" action="{{ route('admin.redemptions.ship', $r) }}">
                        @csrf @method('PATCH')
                        <x-btn size="sm">Tandai Dikirim</x-btn>
                    </form>
                @endif
            </div>
        @empty
            <x-empty-state title="Belum ada penukaran" description="Penukaran dari siswa akan muncul di sini." />
        @endforelse
    </x-card>
</x-panel-layout>
