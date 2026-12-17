<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use NotificationChannels\WebPush\HasPushSubscriptions;
use Spatie\LaravelPasskeys\Models\Concerns\HasPasskeys;
use Spatie\LaravelPasskeys\Models\Concerns\InteractsWithPasskeys;

/**
 * Gebruiker uit de gedeelde database van de website.
 *
 * @property int $id
 * @property string $username
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property bool $is_banned
 * @property string|null $profile_photo_path
 * @property int|null $chat_read_message_id
 * @property array<string, bool>|null $push_preferences
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Profile|null $profile
 * @property-read int|null $total_games_played
 * @property-read int|null $total_games_won
 * @property-read int|null $total_cups_won
 * @property-read int|string|null $total_points
 * @property-read float|string|null $average_points
 */
#[Fillable(['username', 'name', 'email', 'password', 'is_banned'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements HasPasskeys
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, InteractsWithPasskeys, Notifiable, TwoFactorAuthenticatable;

    /**
     * Deze rollen mogen inloggen in de app.
     *
     * @var list<string>
     */
    public const APP_ROLES = ['admin', 'member'];

    /**
     * Alleen deze rol speelt mee: in lijsten, standen en wedstrijden (de admin dus niet).
     */
    public const PLAYER_ROLE = 'member';

    /**
     * De soorten meldingen op de telefoon die je los aan of uit zet. Standaard staat alles aan.
     *
     * @var array<string, array{label: string, description: string}>
     */
    public const PUSH_TYPES = [
        'chat' => ['label' => 'Chatberichten', 'description' => 'Bij elk nieuw bericht in de chat.'],
        'mentions' => ['label' => 'Als iemand je noemt', 'description' => 'Als iemand @jouwnaam typt, ook als chatberichten uit staan.'],
        'birthdays' => ['label' => 'Verjaardagen', 'description' => 'Om 9 uur als er iemand jarig is.'],
    ];

    /**
     * Map (op de storage van de site) met zelf gekozen profielfoto's. Alleen hieruit wordt ooit iets verwijderd;
     * de standaardfoto's in members/ blijven altijd staan.
     */
    public const CUSTOM_PHOTO_DIRECTORY = 'profile-photos';

    /**
     * @return HasOne<Profile, $this>
     */
    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    /**
     * @return HasMany<GamePlayer, $this>
     */
    public function gamePlayers(): HasMany
    {
        return $this->hasMany(GamePlayer::class);
    }

    /**
     * Rollen via de tabellen van spatie/laravel-permission op de website.
     *
     * @return MorphToMany<Role, $this>
     */
    public function roles(): MorphToMany
    {
        return $this->morphToMany(Role::class, 'model', 'model_has_roles', 'model_id', 'role_id');
    }

    /**
     * Spelers: rol member en niet geblokkeerd. De admin hoort hier niet bij.
     *
     * @param  Builder<User>  $query
     */
    public function scopePlayers(Builder $query): void
    {
        $query->where('is_banned', false)
            ->whereHas('roles', fn (Builder $query) => $query->where('name', self::PLAYER_ROLE));
    }

    /**
     * Iedereen die de app mag gebruiken (admin en members, niet geblokkeerd).
     *
     * @param  Builder<User>  $query
     */
    public function scopeAppUsers(Builder $query): void
    {
        $query->where('is_banned', false)
            ->whereHas('roles', fn (Builder $query) => $query->whereIn('name', self::APP_ROLES));
    }

    /**
     * Voegt de totalen toe die op de Stand en de spelerspagina staan, alleen over afgeronde wedstrijden:
     * total_games_played, total_games_won, total_cups_won, total_points en average_points.
     * Met een jaar telt alleen dat jaar mee.
     *
     * @param  Builder<User>  $query
     */
    public function scopeWithGameStats(Builder $query, ?int $year = null): void
    {
        $completed = fn (Builder $query): Builder => self::onlyCompletedGames($query, $year);

        $query->withCount([
            'gamePlayers as total_games_played' => $completed,
            'gamePlayers as total_games_won' => fn (Builder $query) => $completed($query)->where('is_winner', true),
            'gamePlayers as total_cups_won' => fn (Builder $query) => $completed($query)->where('position', 1),
        ])
            ->withSum(['gamePlayers as total_points' => $completed], 'points')
            ->withAvg(['gamePlayers as average_points' => $completed], 'points');
    }

    /**
     * @param  Builder<GamePlayer>  $query
     * @return Builder<GamePlayer>
     */
    private static function onlyCompletedGames(Builder $query, ?int $year): Builder
    {
        return $query->inCompletedGame($year);
    }

    /**
     * Speelt mee (rol member, niet geblokkeerd); de admin dus niet.
     */
    public function isPlayer(): bool
    {
        return ! $this->is_banned
            && $this->roles()->where('name', self::PLAYER_ROLE)->exists();
    }

    /**
     * Mag inloggen: rol admin of member en niet geblokkeerd.
     */
    public function canUseApp(): bool
    {
        return ! $this->is_banned
            && $this->roles()->whereIn('name', self::APP_ROLES)->exists();
    }

    /**
     * Aantal komende agenda-items waarop deze speler nog niet heeft gereageerd.
     * De admin is geen speler en wordt niet uitgenodigd, dus die heeft er nooit.
     */
    public function unansweredEventsCount(): int
    {
        if (! static::query()->players()->whereKey($this->id)->exists()) {
            return 0;
        }

        return Event::query()
            ->upcoming()
            ->whereDoesntHave('attendances', fn (Builder $query) => $query->where('user_id', $this->id))
            ->count();
    }

    /**
     * De gebruikersnaam zoals hij overal getoond wordt: met een hoofdletter.
     */
    public function displayName(): string
    {
        return Str::ucfirst($this->username);
    }

    /**
     * Aantal chatberichten van anderen dat deze gebruiker nog niet heeft gezien.
     */
    public function unreadChatMessagesCount(): int
    {
        $readId = $this->chatReadMessageId();

        return ChatMessage::query()
            ->where('user_id', '!=', $this->id)
            ->whereNull('deleted_at')
            ->when($readId, fn (Builder $query, int $readId) => $query->where('id', '>', $readId))
            ->count();
    }

    /**
     * Onthoudt dat deze gebruiker de chat tot en met het nieuwste bericht heeft gezien.
     */
    public function markChatAsRead(): void
    {
        $latestId = ChatMessage::query()->max('id');

        if ($latestId === null || (int) $latestId === $this->chatReadMessageId()) {
            return;
        }

        // Zonder updated_at aan te passen: lezen is geen wijziging van het account.
        static::query()->whereKey($this->id)->update(['chat_read_message_id' => (int) $latestId]);
    }

    /**
     * Altijd vers uit de database, want de ingelogde gebruiker kan van vóór het laatste lezen zijn.
     */
    /**
     * Wil deze speler meldingen van deze soort (zie {@see self::PUSH_TYPES})?
     */
    public function wantsPush(string $type): bool
    {
        $preferences = array_key_exists('push_preferences', $this->getAttributes())
            ? $this->push_preferences
            : static::query()->whereKey($this->id)->first(['id', 'push_preferences'])?->push_preferences;

        return (bool) ($preferences[$type] ?? true);
    }

    /**
     * Heeft deze speler het bericht al gezien (de chat stond open toen het binnenkwam)?
     */
    public function hasSeenChatMessage(ChatMessage $message): bool
    {
        return ($this->chatReadMessageId() ?? 0) >= $message->id;
    }

    private function chatReadMessageId(): ?int
    {
        $readId = static::query()->whereKey($this->id)->value('chat_read_message_id');

        return $readId === null ? null : (int) $readId;
    }

    /**
     * Eigen gekozen foto, anders de standaardfoto van de site (members/…).
     */
    public function avatarUrl(): ?string
    {
        $path = $this->profile_photo_path ?? $this->loadMissing('profile')->profile?->image_path;

        return $path ? config('tripleb.site_url').'/storage/'.ltrim($path, '/') : null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_banned' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
            'push_preferences' => 'array',
        ];
    }

    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }
}
