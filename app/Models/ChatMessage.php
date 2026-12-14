<?php

namespace App\Models;

use Database\Factories\ChatMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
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
 * @property Carbon|null $edited_at
 * @property Carbon $created_at
 * @property-read bool $starred_by_me
 */
#[Fillable(['user_id', 'reply_to_id', 'body', 'image_path'])]
class ChatMessage extends Model
{
    /** Zo lang na het versturen kun je een bericht nog bewerken of verwijderen. */
    public const CHANGE_WINDOW_MINUTES = 15;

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
     * Wie dit bericht een ster heeft gegeven (ieder voor zichzelf).
     *
     * @return BelongsToMany<User, $this>
     */
    public function starredBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'chat_message_stars')->withTimestamps();
    }

    /**
     * Antwoorden op dit bericht (met een citaat ervan).
     *
     * @return HasMany<ChatMessage, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'reply_to_id');
    }

    /**
     * Bewerken en verwijderen kan alleen kort na het versturen.
     */
    public function isWithinChangeWindow(): bool
    {
        return $this->created_at->greaterThan(now()->subMinutes(self::CHANGE_WINDOW_MINUTES));
    }

    /**
     * Een bericht waarop al iemand heeft geantwoord, blijft staan: anders klopt het gesprek niet meer.
     */
    public function canBeDeleted(): bool
    {
        if ($this->isDeleted() || ! $this->isWithinChangeWindow()) {
            return false;
        }

        $hasReplies = array_key_exists('has_replies', $this->getAttributes())
            ? (bool) $this->getAttribute('has_replies')
            : $this->replies()->whereNull('deleted_at')->exists();

        return ! $hasReplies;
    }

    /**
     * Alleen de tekst van een bericht is te bewerken.
     */
    public function canBeEdited(): bool
    {
        return ! $this->isDeleted() && $this->body !== null && $this->isWithinChangeWindow();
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
            'edited_at' => 'datetime',
            'starred_by_me' => 'boolean',
        ];
    }
}
