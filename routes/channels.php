<?php

use App\Models\Conversation;
use Illuminate\Support\Facades\Broadcast;

// Hanya peserta percakapan yang boleh mendengarkan kanal chat.
Broadcast::channel('conversation.{id}', function ($user, int $id) {
    $conversation = Conversation::find($id);

    return $conversation && $conversation->hasParticipant($user);
});
