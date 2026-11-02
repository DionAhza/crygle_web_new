<x-panel-layout title="Merchandise" heading="Merchandise" subtitle="Hadiah yang bisa ditukar siswa dengan poin afiliasi." width="max-w-5xl">
    <x-slot name="actions">
        <x-btn :href="route('admin.redemptions.index')" variant="secondary">Daftar Penukaran</x-btn>
    </x-slot>

    <x-flash />

    <x-card>
        <h2 class="text-sm font-bold text-slate-800">Tambah Merchandise</h2>
        <form method="POST" action="{{ route('admin.merchandise.store') }}" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_2fr_auto] lg:items-end">
            @csrf
            <x-form-field label="Nama" name="name" for="m-name"><x-text-input id="m-name" name="name" :value="old('name')" required maxlength="120" /></x-form-field>
            <x-form-field label="Poin" name="points_required" for="m-points"><x-text-input id="m-points" name="points_required" type="number" min="1" :value="old('points_required')" required /></x-form-field>
            <x-form-field label="Stok" name="stock" for="m-stock"><x-text-input id="m-stock" name="stock" type="number" min="0" :value="old('stock', 0)" required /></x-form-field>
            <x-form-field label="URL gambar (opsional)" name="image_url" for="m-img"><x-text-input id="m-img" name="image_url" type="url" :value="old('image_url')" placeholder="https://…" /></x-form-field>
            <input type="hidden" name="is_active" value="1">
            <x-btn>+ Tambah</x-btn>
        </form>
    </x-card>

    <x-card padding="p-0" class="mt-6 overflow-hidden">
        <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
            <h2 class="text-sm font-bold text-slate-800">Daftar Merchandise</h2>
            <x-badge tone="brand">{{ $items->count() }} item</x-badge>
        </div>
        @forelse ($items as $item)
            <div class="flex flex-wrap items-center gap-3 border-b border-slate-50 px-6 py-4 last:border-0">
                <form method="POST" action="{{ route('admin.merchandise.update', $item) }}" class="grid flex-1 grid-cols-2 items-center gap-2 sm:grid-cols-[2fr_1fr_1fr_auto_auto]">
                    @csrf @method('PATCH')
                    <x-text-input name="name" :value="$item->name" required maxlength="120" class="!h-10 col-span-2 sm:col-span-1" aria-label="Nama" />
                    <x-text-input name="points_required" type="number" min="1" :value="$item->points_required" required class="!h-10" aria-label="Poin" />
                    <x-text-input name="stock" type="number" min="0" :value="$item->stock" required class="!h-10" aria-label="Stok" />
                    <input type="hidden" name="image_url" value="{{ $item->image_url }}">
                    <label class="flex items-center gap-2 text-xs text-slate-600">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" @checked($item->is_active) class="rounded border-slate-300 text-brand focus:ring-brand"> Aktif
                    </label>
                    <x-btn variant="soft" size="sm">Simpan</x-btn>
                </form>
                <x-badge tone="slate">{{ $item->redemptions_count }}× ditukar</x-badge>
                <form method="POST" action="{{ route('admin.merchandise.destroy', $item) }}" onsubmit="return confirm('Hapus merchandise ini?')">
                    @csrf @method('DELETE')
                    <x-btn variant="danger-soft" size="sm">Hapus</x-btn>
                </form>
            </div>
        @empty
            <x-empty-state title="Belum ada merchandise" description="Tambahkan merchandise pertama lewat formulir di atas."
                           icon="M12 8v13m0-13a4 4 0 00-4-4 2.5 2.5 0 000 5h4zm0 0a4 4 0 014-4 2.5 2.5 0 010 5h-4zM4 12h16v8a1 1 0 01-1 1H5a1 1 0 01-1-1v-8zM3 9h18v3H3z" />
        @endforelse
    </x-card>
</x-panel-layout>
