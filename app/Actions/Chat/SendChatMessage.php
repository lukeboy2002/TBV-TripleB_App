<?php

namespace App\Actions\Chat;

use App\Events\ChatMessageSent;
use App\Models\ChatMessage;
use App\Models\User;

class SendChatMessage
{
    /**
     * Plaatst een bericht in de groepschat en stuurt het live naar iedereen die de chat open heeft.
     */
    public function __invoke(User $user, string $body): ChatMessage
    {
        $message = ChatMessage::query()->create([
            'user_id' => $user->id,
            'body' => trim($body),
        ]);

        ChatMessageSent::dispatch($message->id, $user->id);

        return $message;
    }
}
