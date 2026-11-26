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
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Profile|null $profile
 */
#[Fillable(['username', 'name', 'email', 'password', 'is_banned'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Alleen deze rollen mogen de app gebruiken.
     *
     * @var list<string>
     */
    public const PLAYER_ROLES = ['admin', 'member'];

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
     * Spelers: rol admin of member en niet geblokkeerd.
     *
     * @param  Builder<User>  $query
     */
    public function scopePlayers(Builder $query): void
    {
        $query->where('is_banned', false)
            ->whereHas('roles', fn (Builder $query) => $query->whereIn('name', self::PLAYER_ROLES));
    }

    public function isPlayer(): bool
    {
        return ! $this->is_banned
            && $this->roles()->whereIn('name', self::PLAYER_ROLES)->exists();
    }

    public function avatarUrl(): ?string
    {
        $path = $this->loadMissing('profile')->profile->image_path ?? $this->profile_photo_path;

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
