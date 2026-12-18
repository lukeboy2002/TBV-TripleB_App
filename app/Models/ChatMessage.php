<?php

namespace App\Models;

use Database\Factories\ChatMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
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
     * De poll in dit bericht, als het een poll is.
     *
     * @return HasOne<ChatPoll, $this>
     */
    public function poll(): HasOne
    {
        return $this->hasOne(ChatPoll::class);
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

    /** Een @naam in een bericht: @ gevolgd door een gebruikersnaam (letters, cijfers, - en _). */
    public const MENTION_PATTERN = '/(?<![\\w@])@([A-Za-z0-9_-]+)/';

    /**
     * De gebruikersnamen die met @naam in het bericht genoemd worden, in kleine letters.
     *
     * @return list<string>
     */
    public function mentionedUsernames(): array
    {
        if ($this->body === null || $this->isDeleted()) {
            return [];
        }

        preg_match_all(self::MENTION_PATTERN, $this->body, $matches);

        return array_values(array_unique(array_map(Str::lower(...), $matches[1])));
    }

    /**
     * De tekst als veilige HTML, met elke @naam van een bestaande speler vet gemaakt. Wie jij bent, valt extra op.
     *
     * @param  array<string, string>  $people  gebruikersnaam (kleine letters) => naam zoals getoond
     */
    public function bodyHtml(array $people, ?string $myUsername = null): HtmlString
    {
        $html = preg_replace_callback(self::MENTION_PATTERN, function (array $match) use ($people, $myUsername): string {
            $username = Str::lower($match[1]);

            if (! array_key_exists($username, $people)) {
                return $match[0];
            }

            $class = $username === Str::lower((string) $myUsername) ? 'rounded bg-amber-400/25 px-0.5 font-bold text-amber-300' : 'font-bold';

            return '<span class="'.$class.'">@'.e($people[$username]).'</span>';
        }, e((string) $this->body));

        return new HtmlString((string) $html);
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
        $poll = $this->body === null && ! $this->isDeleted() ? $this->loadMissing('poll')->poll : null;

        return match (true) {
            $this->isDeleted() => 'Dit bericht is verwijderd',
            $this->body !== null => Str::limit(Str::squish($this->body), $length),
            $poll !== null => 'Poll: '.Str::limit($poll->question, $length),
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
