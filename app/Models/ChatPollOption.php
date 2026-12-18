<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Een keuze in een poll.
 *
 * @property int $id
 * @property int $chat_poll_id
 * @property string $label
 * @property int $position
 */
#[Fillable(['chat_poll_id', 'label', 'position'])]
class ChatPollOption extends Model
{
    /**
     * @return BelongsTo<ChatPoll, $this>
     */
    public function poll(): BelongsTo
    {
        return $this->belongsTo(ChatPoll::class, 'chat_poll_id');
    }

    /**
     * @return HasMany<ChatPollVote, $this>
     */
    public function votes(): HasMany
    {
        return $this->hasMany(ChatPollVote::class);
    }
}
