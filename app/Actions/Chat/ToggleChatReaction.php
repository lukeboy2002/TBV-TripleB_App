<?php

namespace App\Actions\Chat;

use App\Events\ChatReactionChanged;
use App\Models\ChatMessage;
use App\Models\ChatMessageReaction;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class ToggleChatReaction
{
    /**
     * Zoals in WhatsApp: dezelfde emoji nog eens kiezen haalt je reactie weg, een andere vervangt hem.
     */
    public function __invoke(User $user, ChatMessage $message, string $emoji): void
    {
        if (! in_array($emoji, ChatMessageReaction::EMOJIS, true)) {
            throw ValidationException::withMessages(['emoji' => 'Met deze emoji kun je niet reageren.']);
        }

        $existing = ChatMessageReaction::query()
            ->where('chat_message_id', $message->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing?->emoji === $emoji) {
            $existing->delete();
        } else {
            ChatMessageReaction::query()->updateOrCreate(
                ['chat_message_id' => $message->id, 'user_id' => $user->id],
                ['emoji' => $emoji],
            );
        }

        ChatReactionChanged::dispatch($message->id);
    }
}
