<x-panel-layout title="Tukar Poin" heading="Tukar Poin" subtitle="Tukarkan poin Anda dengan merchandise Crygle Academy."
                width="max-w-5xl" :back="['href' => route('student.affiliate'), 'label' => 'Affiliate']">
    <x-slot name="actions">
        <x-badge tone="amber" class="!px-4 !py-1.5 !text-xs">Saldo: {{ number_format($user->points_balance, 0, ',', '.') }} poin</x-badge>
    </x-slot>

    <x-flash />

    @if ($items->isEmpty())
        <x-card padding="p-0"><x-empty-state title="Belum ada merchandise" description="Merchandise akan ditampilkan di sini setelah ditambahkan admin."
             icon="M12 8v13m0-13a4 4 0 00-4-4 2.5 2.5 0 000 5h4zm0 0a4 4 0 014-4 2.5 2.5 0 010 5h-4zM4 12h16v8a1 1 0 01-1 1H5a1 1 0 01-1-1v-8zM3 9h18v3H3z" /></x-card>
    @else
        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($items as $item)
                @php
                    $enough = $user->points_balance >= $item->points_required;
                    $soldOut = $item->stock < 1;
                @endphp
                <x-card padding="p-0" class="flex flex-col overflow-hidden" x-data="{ open: {{ old('redeem_id') == $item->id ? 'true' : 'false' }} }">
                    <div class="flex h-40 items-center justify-center bg-brand-50">
                        @if ($item->image_url)
                            <img src="{{ $item->image_url }}" alt="{{ $item->name }}" class="h-full w-full object-cover">
                        @else
                            <svg class="h-14 w-14 text-brand/40" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M12 8v13m0-13a4 4 0 00-4-4 2.5 2.5 0 000 5h4zm0 0a4 4 0 014-4 2.5 2.5 0 010 5h-4zM4 12h16v8a1 1 0 01-1 1H5a1 1 0 01-1-1v-8zM3 9h18v3H3z"/></svg>
                        @endif
                    </div>
                    <div class="flex flex-1 flex-col p-5">
                        <h3 class="text-sm font-bold text-slate-800">{{ $item->name }}</h3>
                        <div class="mt-1 flex items-center justify-between text-xs">
                            <span class="font-bold text-brand">{{ number_format($item->points_required, 0, ',', '.') }} poin</span>
                            <span class="text-slate-500">{{ $soldOut ? 'Stok habis' : 'Stok '.$item->stock }}</span>
                        </div>

                        <x-btn type="button" class="mt-4 w-full" :variant="$enough && ! $soldOut ? 'primary' : 'secondary'"
                               :disabled="! $enough || $soldOut" @click="open = ! open">
                            {{ $soldOut ? 'Stok Habis' : ($enough ? 'Tukar Sekarang' : 'Poin Belum Cukup') }}
                        </x-btn>

                        @if ($enough && ! $soldOut)
                            <form x-show="open" x-cloak method="POST" action="{{ route('student.merchandise.redeem', $item) }}" class="mt-4 space-y-3">
                                @csrf
                                <input type="hidden" name="redeem_id" value="{{ $item->id }}">
                                <x-form-field label="Alamat pengiriman" name="shipping_address" :for="'addr-'.$item->id">
                                    <x-textarea :id="'addr-'.$item->id" name="shipping_address" rows="3" required placeholder="Nama penerima, alamat lengkap, kode pos, no. HP">{{ old('redeem_id') == $item->id ? old('shipping_address') : '' }}</x-textarea>
                                </x-form-field>
                                <x-btn class="w-full" onclick="return confirm('Tukar {{ number_format($item->points_required, 0, ',', '.') }} poin dengan {{ e($item->name) }}?')">Konfirmasi Penukaran</x-btn>
                            </form>
                        @endif
                    </div>
                </x-card>
            @endforeach
        </div>
    @endif

    {{-- Riwayat penukaran --}}
    <x-card padding="p-0" class="mt-8 overflow-hidden">
        <div class="border-b border-slate-100 px-6 py-4"><h2 class="text-sm font-bold text-slate-800">Riwayat Penukaran</h2></div>
        @forelse ($redemptions as $r)
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-50 px-6 py-3.5 last:border-0">
                <div class="min-w-0">
                    <div class="truncate text-sm font-semibold text-slate-800">{{ $r->merchandise->name }}</div>
                    <div class="text-[11px] text-slate-500">{{ $r->created_at->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y') }} · {{ number_format($r->points_spent, 0, ',', '.') }} poin</div>
                </div>
                <x-badge :tone="$r->status === 'shipped' ? 'green' : 'amber'">{{ $r->status === 'shipped' ? 'Sudah dikirim' : 'Diproses' }}</x-badge>
            </div>
        @empty
            <x-empty-state title="Belum ada penukaran" class="!py-10" />
        @endforelse
    </x-card>
</x-panel-layout>
