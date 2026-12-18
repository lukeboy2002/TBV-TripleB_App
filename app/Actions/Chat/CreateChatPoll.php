<?php

namespace App\Actions\Chat;

use App\Events\ChatMessageSent;
use App\Models\ChatMessage;
use App\Models\ChatPoll;
use App\Models\User;
use App\Notifications\NewChatMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class CreateChatPoll
{
    /**
     * Plaatst een poll in de chat: een bericht met een vraag en keuzes, live voor iedereen.
     * Wie meldingen voor de chat aan heeft, krijgt er een melding van.
     *
     * @param  list<string>  $options
     */
    public function __invoke(User $user, string $question, array $options, bool $allowsMultiple = false): ChatMessage
    {
        $message = DB::transaction(function () use ($user, $question, $options, $allowsMultiple): ChatMessage {
            $message = ChatMessage::query()->create(['user_id' => $user->id, 'body' => null]);
            $poll = ChatPoll::query()->create(['chat_message_id' => $message->id, 'question' => $question, 'allows_multiple' => $allowsMultiple]);

            foreach ($options as $position => $label) {
                $poll->options()->create(['label' => $label, 'position' => $position]);
            }

            return $message;
        });

        ChatMessageSent::dispatch($message->id, $user->id);

        $recipients = User::query()->appUsers()->whereKeyNot($user->id)->whereHas('pushSubscriptions')->get()
            ->filter(fn (User $recipient): bool => $recipient->wantsPush('chat'));
        Notification::send($recipients, new NewChatMessage($message));

        return $message;
    }
}
