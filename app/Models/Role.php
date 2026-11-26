<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Rol uit spatie/laravel-permission van de website (admin, member, user).
 * Deze app leest de rollen alleen; beheer gebeurt op de website.
 *
 * @property int $id
 * @property string $name
 * @property string $guard_name
 */
#[Fillable(['name', 'guard_name'])]
class Role extends Model {}
