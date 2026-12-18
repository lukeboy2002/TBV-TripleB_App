<?php

namespace App\Actions\Chat;

use App\Events\ChatMessageDeleted;
use App\Models\ChatMessage;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class DeleteChatMessage
{
    /**
     * Alleen de schrijver mag zijn bericht verwijderen, binnen 15 minuten en alleen zolang er nog niemand op heeft geantwoord. Tekst, foto en reacties gaan weg;
     * het bericht blijft staan als "Dit bericht is verwijderd", zodat antwoorden erop nog kloppen.
     */
    public function __invoke(User $user, ChatMessage $message): void
    {
        if ($message->user_id !== $user->id) {
            throw new AuthorizationException('Je kunt alleen je eigen berichten verwijderen.');
        }

        if ($message->isDeleted()) {
            return;
        }

        if (! $message->isWithinChangeWindow()) {
            throw ValidationException::withMessages(['message' => 'Dit bericht is ouder dan '.ChatMessage::CHANGE_WINDOW_MINUTES.' minuten en kan niet meer verwijderd worden.']);
        }

        if (! $message->canBeDeleted()) {
            throw ValidationException::withMessages(['message' => 'Op dit bericht is al geantwoord, dus het blijft staan.']);
        }

        $imagePath = $message->image_path;

        DB::transaction(function () use ($message): void {
            $message->reactions()->delete();
            $message->starredBy()->detach();
            $message->poll()->delete();
            $message->forceFill(['body' => null, 'image_path' => null, 'deleted_at' => now()])->save();
        });

        if ($imagePath !== null) {
            Storage::disk('tripleb')->delete($imagePath);
        }

        ChatMessageDeleted::dispatch($message->id);
    }
}
