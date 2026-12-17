<?php

namespace App\Models;

use App\Models\Concerns\SanitizesHtml;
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
 * @property int|null $birthday_day
 * @property int|null $birthday_month
 * @property string|null $phone_number
 * @property string|null $image_path
 * @property string|null $cover_path
 */
#[Fillable(['user_id', 'city', 'body', 'birthday', 'birthday_day', 'birthday_month', 'phone_number', 'image_path'])]
class Profile extends Model
{
    use SanitizesHtml;

    /**
     * "Over mij" van de website, veilig om als HTML te tonen.
     */
    public function safeBody(): string
    {
        return $this->sanitizeHtml($this->body);
    }

    /**
     * De eerstvolgende verjaardag vanaf vandaag (vandaag telt mee). Wie op 29 februari jarig is,
     * viert het in een gewoon jaar op 28 februari.
     */
    public function nextBirthday(?Carbon $today = null): ?Carbon
    {
        if ($this->birthday_day === null || $this->birthday_month === null) {
            return null;
        }

        $today = ($today ?? now())->copy()->startOfDay();

        foreach ([$today->year, $today->year + 1] as $year) {
            $day = min($this->birthday_day, Carbon::create($year, $this->birthday_month)->daysInMonth);
            $birthday = Carbon::create($year, $this->birthday_month, $day)->startOfDay();

            if ($birthday->greaterThanOrEqualTo($today)) {
                return $birthday;
            }
        }

        return null;
    }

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
