<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['conversation_id', 'sender_id', 'message', 'attachment_url', 'attachment_name'])]
class Message extends Model
{
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /** Bentuk JSON yang dipakai UI chat (polling maupun broadcast). */
    public function toChatArray(?User $viewer = null): array
    {
        $this->loadMissing('sender:id,name,avatar_url');

        return [
            'id' => $this->id,
            'sender_id' => $this->sender_id,
            'sender_name' => $this->sender->name,
            'mine' => $viewer ? $viewer->id === $this->sender_id : false,
            'message' => $this->message,
            'attachment_name' => $this->attachment_name,
            'attachment_url' => $this->attachment_url
                ? route('chat.attachment', $this)
                : null,
            'time' => $this->created_at->copy()->timezone('Asia/Jakarta')->format('H:i'),
            'date' => $this->created_at->copy()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y'),
        ];
    }
}
