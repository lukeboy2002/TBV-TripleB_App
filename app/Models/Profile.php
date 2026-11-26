<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string|null $city
 * @property string|null $body
 * @property Carbon|null $birthday
 * @property string|null $phone_number
 * @property string|null $image_path
 * @property string|null $cover_path
 */
#[Fillable(['user_id', 'city', 'body', 'birthday', 'phone_number', 'image_path'])]
class Profile extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birthday' => 'date',
        ];
    }
}
