<?php

namespace App\Models;

use Database\Factories\ChatMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Een bericht in de groepschat.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $reply_to_id
 * @property string|null $body
 * @property string|null $image_path
 * @property Carbon|null $deleted_at
 */
#[Fillable(['user_id', 'reply_to_id', 'body', 'image_path'])]
class ChatMessage extends Model
{
    /** @use HasFactory<ChatMessageFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Het bericht waarop dit een antwoord is.
     *
     * @return BelongsTo<ChatMessage, $this>
     */
    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(ChatMessage::class, 'reply_to_id');
    }

    /**
     * Korte weergave voor een citaat: de tekst, of "Foto" als er alleen een foto is.
     */
    public function excerpt(int $length = 80): string
    {
        return match (true) {
            $this->isDeleted() => 'Dit bericht is verwijderd',
            $this->body !== null => Str::limit(Str::squish($this->body), $length),
            default => 'Foto',
        };
    }

    /**
     * @return HasMany<ChatMessageReaction, $this>
     */
    public function reactions(): HasMany
    {
        return $this->hasMany(ChatMessageReaction::class);
    }

    public function isDeleted(): bool
    {
        return $this->deleted_at !== null;
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? Storage::disk('tripleb')->url($this->image_path) : null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'deleted_at' => 'datetime',
        ];
    }
}
