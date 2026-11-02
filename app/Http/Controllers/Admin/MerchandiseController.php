<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Merchandise;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MerchandiseController extends Controller
{
    public function index(): View
    {
        return view('admin.merchandise.index', [
            'items' => Merchandise::withCount('redemptions')->orderByDesc('id')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Merchandise::create($this->validated($request));

        return back()->with('status', 'Merchandise ditambahkan.');
    }

    public function update(Request $request, Merchandise $merchandise): RedirectResponse
    {
        $merchandise->update($this->validated($request));

        return back()->with('status', 'Merchandise diperbarui.');
    }

    public function destroy(Merchandise $merchandise): RedirectResponse
    {
        // Yang sudah pernah ditukar hanya dinonaktifkan agar riwayat tetap utuh.
        if ($merchandise->redemptions()->exists()) {
            $merchandise->update(['is_active' => false]);

            return back()->with('status', 'Merchandise sudah pernah ditukar, jadi dinonaktifkan (bukan dihapus).');
        }

        $merchandise->delete();

        return back()->with('status', 'Merchandise dihapus.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'points_required' => ['required', 'integer', 'min:1', 'max:10000000'],
            'stock' => ['required', 'integer', 'min:0', 'max:100000'],
            'image_url' => ['nullable', 'url', 'max:500'],
        ], [
            'name.required' => 'Nama merchandise wajib diisi.',
            'points_required.required' => 'Poin yang dibutuhkan wajib diisi.',
            'stock.required' => 'Stok wajib diisi.',
            'image_url.url' => 'URL gambar tidak valid.',
        ]);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
