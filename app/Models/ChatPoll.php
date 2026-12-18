<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * Een poll in de chat: een vraag met keuzes, bij een chatbericht.
 *
 * @property int $id
 * @property int $chat_message_id
 * @property string $question
 * @property bool $allows_multiple
 */
#[Fillable(['chat_message_id', 'question', 'allows_multiple'])]
class ChatPoll extends Model
{
    public const MIN_OPTIONS = 2;

    public const MAX_OPTIONS = 6;

    /**
     * @return BelongsTo<ChatMessage, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(ChatMessage::class, 'chat_message_id');
    }

    /**
     * @return HasMany<ChatPollOption, $this>
     */
    public function options(): HasMany
    {
        return $this->hasMany(ChatPollOption::class)->orderBy('position');
    }

    /**
     * @return HasManyThrough<ChatPollVote, ChatPollOption, $this>
     */
    public function votes(): HasManyThrough
    {
        return $this->hasManyThrough(ChatPollVote::class, ChatPollOption::class);
    }

    /**
     * Hoeveel verschillende mensen hebben gestemd.
     */
    public function voterCount(): int
    {
        return $this->options->flatMap->votes->pluck('user_id')->unique()->count();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'allows_multiple' => 'boolean',
        ];
    }
}
