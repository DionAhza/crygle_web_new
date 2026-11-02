<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReferralService
{
    public function __construct(private PointService $points) {}

    /** Menautkan pengguna baru ke pemilik kode referral (abaikan kode tidak valid / milik sendiri). */
    public function attach(User $newUser, ?string $code): ?Referral
    {
        $code = strtoupper(trim((string) $code));
        if ($code === '') {
            return null;
        }

        $referrer = User::where('referral_code', $code)->first();
        if (! $referrer || $referrer->is($newUser)) {
            return null;
        }

        return Referral::firstOrCreate(
            ['referred_id' => $newUser->id],
            ['referrer_id' => $referrer->id, 'status' => 'pending', 'points_awarded' => 0],
        );
    }

    /** Dipanggil saat pembayaran kelas berbayar lunas; memberi bonus sekali saja ke pereferal. */
    public function handlePaid(Enrollment $enrollment): void
    {
        $enrollment->loadMissing('course', 'student');
        if ($enrollment->course->isFree()) {
            return;
        }

        DB::transaction(function () use ($enrollment) {
            $referral = Referral::where('referred_id', $enrollment->student_id)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->first();
            if (! $referral) {
                return;
            }

            $bonus = max(0, (int) config('crygle.referral_bonus_points'));
            $referral->update(['status' => 'successful', 'points_awarded' => $bonus]);

            if ($bonus > 0) {
                $this->points->credit(
                    $referral->referrer,
                    $bonus,
                    'referral_bonus',
                    'Bonus referral: '.$enrollment->student->name.' membeli kelas',
                );
            }
        });
    }
}
