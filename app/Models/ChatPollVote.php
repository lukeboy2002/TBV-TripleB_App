<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Een stem op een keuze in een poll.
 *
 * @property int $id
 * @property int $chat_poll_option_id
 * @property int $user_id
 */
#[Fillable(['chat_poll_option_id', 'user_id'])]
class ChatPollVote extends Model
{
    /**
     * @return BelongsTo<ChatPollOption, $this>
     */
    public function option(): BelongsTo
    {
        return $this->belongsTo(ChatPollOption::class, 'chat_poll_option_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
