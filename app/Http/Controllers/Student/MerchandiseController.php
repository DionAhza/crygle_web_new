<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Merchandise;
use App\Services\RedemptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class MerchandiseController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('student.merchandise', [
            'user' => $user,
            'items' => Merchandise::active()->orderBy('points_required')->get(),
            'redemptions' => $user->redemptions()->with('merchandise:id,name,image_url')->latest()->get(),
        ]);
    }

    public function redeem(Request $request, Merchandise $merchandise, RedemptionService $service): RedirectResponse
    {
        $data = $request->validate([
            'shipping_address' => ['required', 'string', 'min:10', 'max:500'],
        ], [
            'shipping_address.required' => 'Alamat pengiriman wajib diisi.',
            'shipping_address.min' => 'Alamat pengiriman terlalu singkat.',
        ]);

        try {
            $service->redeem($request->user(), $merchandise, $data['shipping_address']);
        } catch (RuntimeException $e) {
            return back()->withErrors(['redeem' => $e->getMessage()])->withInput();
        }

        return redirect()->route('student.merchandise.index')
            ->with('status', 'Penukaran berhasil. Tim kami akan segera mengirim '.$merchandise->name.'.');
    }
}
