<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MerchandiseRedemption;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class RedemptionController extends Controller
{
    public function index(): View
    {
        return view('admin.merchandise.redemptions', [
            'redemptions' => MerchandiseRedemption::with(['user:id,name,email', 'merchandise:id,name'])
                ->orderByRaw("status = 'pending' desc")->latest('id')->get(),
        ]);
    }

    public function ship(MerchandiseRedemption $redemption): RedirectResponse
    {
        $redemption->update(['status' => 'shipped']);

        return back()->with('status', 'Penukaran ditandai sudah dikirim.');
    }
}
