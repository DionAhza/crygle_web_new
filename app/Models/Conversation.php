<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['type', 'name', 'course_id'])]
class Conversation extends Model
{
    public const PERSONAL = 'personal';

    public const GROUP = 'group';

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'conversation_user')->withPivot('last_read_at');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    public function isGroup(): bool
    {
        return $this->type === self::GROUP;
    }

    public function hasParticipant(User $user): bool
    {
        return $this->participants()->whereKey($user->id)->exists();
    }

    /** Nama yang ditampilkan untuk pengguna tertentu (lawan bicara untuk percakapan personal). */
    public function titleFor(User $user): string
    {
        if ($this->isGroup()) {
            return $this->name ?: 'Grup Kelas';
        }

        $other = $this->participants->firstWhere('id', '!=', $user->id);

        return $other?->name ?? 'Percakapan';
    }
}
