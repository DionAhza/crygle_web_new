<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Services\PointService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AffiliateController extends Controller
{
    public function index(Request $request, PointService $points): View
    {
        $user = $request->user();

        return view('student.affiliate', [
            'user' => $user,
            'link' => url('/register').'?ref='.$user->referral_code,
            'referrals' => $user->referrals()->with('referred:id,name')->latest()->get(),
            'histories' => $user->pointHistories()->latest('id')->limit(20)->get(),
            'bonus' => (int) config('crygle.referral_bonus_points'),
            'pointValue' => $points->pointValue(),
        ]);
    }
}
