<?php

namespace App\Services;

use App\Models\Enrollment;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Diskon poin pada checkout: poin dipotong saat dipakai dan dikembalikan bila dilepas/diubah. */
class CheckoutPointService
{
    public function __construct(private PointService $points) {}

    /** Poin maksimum yang boleh dipakai: terbatas saldo, harga, dan sisa tagihan minimal. */
    public function maxUsable(Enrollment $enrollment): int
    {
        $enrollment->loadMissing('course', 'student');
        $price = (int) round((float) $enrollment->course->price);
        $room = $price - (int) config('crygle.min_payable_idr');
        if ($room <= 0) {
            return 0;
        }

        $available = (int) $enrollment->student->points_balance + (int) $enrollment->points_used;

        return max(0, min($available, intdiv($room, $this->points->pointValue())));
    }

    public function discountAmount(Enrollment $enrollment): int
    {
        return $this->points->toRupiah((int) $enrollment->points_used);
    }

    /** Total yang harus dibayar setelah diskon poin (rupiah). */
    public function payable(Enrollment $enrollment): int
    {
        $enrollment->loadMissing('course');

        return max(0, (int) round((float) $enrollment->course->price) - $this->discountAmount($enrollment));
    }

    /** Menetapkan jumlah poin yang dipakai (0 = lepas). */
    public function apply(Enrollment $enrollment, int $requested): void
    {
        if ($enrollment->isPaid()) {
            throw new InvalidArgumentException('Pendaftaran sudah dibayar.');
        }
        $enrollment->loadMissing('course', 'student');

        DB::transaction(function () use ($enrollment, $requested) {
            $enrollment = Enrollment::whereKey($enrollment->id)->lockForUpdate()->first()->load('course', 'student');
            $student = $enrollment->student;

            // Kembalikan dulu poin yang sebelumnya dipakai, lalu pakai jumlah baru.
            if ($enrollment->points_used > 0) {
                $this->points->credit($student, $enrollment->points_used, 'course_discount',
                    'Pengembalian poin diskon: '.$enrollment->course->title);
                $enrollment->points_used = 0;
            }

            $use = max(0, min($requested, $this->maxUsable($enrollment)));
            if ($use > 0) {
                $this->points->debit($student, $use, 'course_discount',
                    'Diskon poin untuk kelas: '.$enrollment->course->title);
            }

            $enrollment->forceFill(['points_used' => $use])->saveQuietly();
        });
    }
}
