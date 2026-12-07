<?php

namespace App\Models;

use App\Models\Concerns\SanitizesHtml;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Agenda-item van de website.
 *
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property string $slug
 * @property string|null $description
 * @property string $body
 * @property Carbon $date
 * @property Carbon|null $end_date
 * @property string|null $image_path
 * @property bool $private
 */
#[Fillable(['user_id', 'title', 'slug', 'description', 'body', 'date', 'end_date', 'image_path', 'private'])]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    use SanitizesHtml;

    /**
     * Zelfde route-sleutel als de website: /agenda/{slug}.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Unieke slug op basis van de titel, net als op de website (titel, titel-1, titel-2 …).
     */
    public static function uniqueSlugFor(string $title): string
    {
        $base = Str::slug($title) ?: 'event';
        $slug = $base;
        $suffix = 1;

        while (static::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    /**
     * De tekst van de uitnodiging, veilig om als HTML te tonen.
     */
    public function safeBody(): string
    {
        return $this->sanitizeHtml($this->body);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<EventAttendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(EventAttendance::class);
    }

    /**
     * Komende events, inclusief events die vandaag al begonnen zijn.
     *
     * @param  Builder<Event>  $query
     */
    public function scopeUpcoming(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('date', '>=', now()->startOfDay())
            ->orWhere('end_date', '>=', now()))
            ->orderBy('date');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'datetime',
            'end_date' => 'datetime',
            'private' => 'boolean',
        ];
    }
}
