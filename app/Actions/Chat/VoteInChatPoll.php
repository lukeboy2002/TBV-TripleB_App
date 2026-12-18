<?php

namespace App\Actions\Chat;

use App\Events\ChatPollVoted;
use App\Models\ChatPollOption;
use App\Models\ChatPollVote;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class VoteInChatPoll
{
    /**
     * Stemt op een keuze, of haalt je stem weg als je er al op stemde.
     * Bij een poll met één keuze vervangt een nieuwe stem je vorige.
     */
    public function __invoke(User $user, ChatPollOption $option): void
    {
        $poll = $option->loadMissing('poll')->poll;

        DB::transaction(function () use ($user, $option, $poll): void {
            $existing = ChatPollVote::query()->where('chat_poll_option_id', $option->id)->where('user_id', $user->id)->first();

            if ($existing) {
                $existing->delete();

                return;
            }

            if (! $poll->allows_multiple) {
                ChatPollVote::query()->where('user_id', $user->id)->whereIn('chat_poll_option_id', $poll->options()->select('id'))->delete();
            }

            ChatPollVote::query()->create(['chat_poll_option_id' => $option->id, 'user_id' => $user->id]);
        });

        ChatPollVoted::dispatch($poll->chat_message_id);
    }
}
