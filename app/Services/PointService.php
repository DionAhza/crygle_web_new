<?php

namespace App\Services;

use App\Models\PointHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Semua perubahan saldo poin lewat sini agar saldo dan riwayat selalu sinkron. */
class PointService
{
    public function credit(User $user, int $amount, string $type, ?string $description = null): PointHistory
    {
        return $this->change($user, abs($amount), $type, $description);
    }

    /** @throws RuntimeException bila saldo tidak cukup */
    public function debit(User $user, int $amount, string $type, ?string $description = null): PointHistory
    {
        return $this->change($user, -abs($amount), $type, $description);
    }

    private function change(User $user, int $amount, string $type, ?string $description): PointHistory
    {
        return DB::transaction(function () use ($user, $amount, $type, $description) {
            // Kunci baris agar dua permintaan bersamaan tidak membuat saldo minus.
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($locked->points_balance + $amount < 0) {
                throw new RuntimeException('Saldo poin tidak cukup.');
            }

            $locked->forceFill(['points_balance' => $locked->points_balance + $amount])->save();
            $user->forceFill(['points_balance' => $locked->points_balance]);
            $user->syncOriginalAttribute('points_balance');

            return PointHistory::create([
                'user_id' => $user->id,
                'amount' => $amount,
                'type' => $type,
                'description' => $description,
            ]);
        });
    }

    public function pointValue(): int
    {
        return max(1, (int) config('crygle.point_value_idr'));
    }

    public function toRupiah(int $points): int
    {
        return $points * $this->pointValue();
    }
}
