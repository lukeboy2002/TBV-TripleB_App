<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Een emoji-reactie op een chatbericht (één per persoon per bericht).
 *
 * @property int $id
 * @property int $chat_message_id
 * @property int $user_id
 * @property string $emoji
 */
#[Fillable(['chat_message_id', 'user_id', 'emoji'])]
class ChatMessageReaction extends Model
{
    /** De emoji's waarmee je kunt reageren, zoals in WhatsApp. */
    public const EMOJIS = ['👍', '❤️', '😂', '😮', '😢', '🙏'];

    /**
     * @return BelongsTo<ChatMessage, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(ChatMessage::class, 'chat_message_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
