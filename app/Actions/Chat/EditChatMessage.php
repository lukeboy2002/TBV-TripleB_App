<?php

namespace App\Actions\Chat;

use App\Events\ChatMessageEdited;
use App\Models\ChatMessage;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class EditChatMessage
{
    /**
     * Alleen de schrijver past de tekst van zijn bericht aan, binnen 15 minuten na het versturen.
     */
    public function __invoke(User $user, ChatMessage $message, string $body): void
    {
        if ($message->user_id !== $user->id) {
            throw new AuthorizationException('Je kunt alleen je eigen berichten bewerken.');
        }

        if (! $message->canBeEdited()) {
            throw ValidationException::withMessages(['message' => 'Dit bericht is ouder dan '.ChatMessage::CHANGE_WINDOW_MINUTES.' minuten en kan niet meer bewerkt worden.']);
        }

        $body = trim($body);

        if ($body === $message->body) {
            return;
        }

        $message->forceFill(['body' => $body, 'edited_at' => now()])->save();

        ChatMessageEdited::dispatch($message->id);
    }
}
