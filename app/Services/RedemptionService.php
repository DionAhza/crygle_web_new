<?php

namespace App\Services;

use App\Models\Merchandise;
use App\Models\MerchandiseRedemption;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RedemptionService
{
    public function __construct(private PointService $points) {}

    /** @throws RuntimeException bila stok habis, nonaktif, atau poin kurang */
    public function redeem(User $user, Merchandise $merchandise, string $address): MerchandiseRedemption
    {
        return DB::transaction(function () use ($user, $merchandise, $address) {
            $item = Merchandise::whereKey($merchandise->id)->lockForUpdate()->firstOrFail();

            if (! $item->is_active) {
                throw new RuntimeException('Merchandise ini tidak tersedia.');
            }
            if ($item->stock < 1) {
                throw new RuntimeException('Stok merchandise habis.');
            }

            // debit melempar RuntimeException bila saldo kurang
            $this->points->debit($user, $item->points_required, 'merch_redeem', 'Penukaran: '.$item->name);
            $item->decrement('stock');

            return MerchandiseRedemption::create([
                'user_id' => $user->id,
                'merchandise_id' => $item->id,
                'points_spent' => $item->points_required,
                'status' => 'pending',
                'shipping_address' => $address,
            ]);
        });
    }
}
