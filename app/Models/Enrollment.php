<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['student_id', 'course_id', 'payment_status', 'midtrans_order_id', 'progress_percent', 'completed_at', 'certificate_code', 'points_used'])]
class Enrollment extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        // Bonus referral diberikan sekali, tepat saat pembayaran kelas berbayar menjadi lunas.
        $award = function (Enrollment $enrollment) {
            if ($enrollment->isPaid()) {
                app(\App\Services\ReferralService::class)->handlePaid($enrollment);
            }
        };
        static::created($award);
        static::updated(fn (Enrollment $e) => $e->wasChanged('payment_status') ? $award($e) : null);
    }

    protected function casts(): array
    {
        return [
            'progress_percent' => 'integer',
            'points_used' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function isPaid(): bool
    {
        return $this->payment_status === 'paid';
    }

    public function isCompleted(): bool
    {
        return $this->completed_at !== null;
    }
}
