<?php

namespace App\Models;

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
     * De tekst komt van de website-editor (HTML). Alleen eenvoudige opmaak blijft over,
     * zonder attributen, zodat er geen scripts of links met javascript in kunnen.
     */
    public function safeBody(): string
    {
        $html = strip_tags($this->body, '<p><br><strong><b><em><i><u><ul><ol><li><h2><h3><h4><blockquote>');

        return (string) preg_replace('/<(\w+)\s[^>]*>/', '<$1>', $html);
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
