<?php

namespace App\Actions\Games;

use App\Actions\Photos\StorePhoto;
use App\Events\GameUpdated;
use App\Models\GamePlayer;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Slaat de bekerfoto op in de storage van de website, zodat de site hem ook toont.
 * Een eenmaal gemaakte foto ligt vast (alleen ongedaan maken van de afvaller haalt hem weg).
 */
class SaveCupPhoto
{
    public function __construct(private StorePhoto $storePhoto) {}

    /**
     * @throws ValidationException
     */
    public function __invoke(GamePlayer $gamePlayer, UploadedFile $photo): void
    {
        if (! $gamePlayer->hasWonCup()) {
            throw ValidationException::withMessages(['cupPhoto' => 'Alleen de bekerwinnaar krijgt een foto.']);
        }

        if ($gamePlayer->cup_photo_path) {
            throw ValidationException::withMessages(['cupPhoto' => 'De bekerfoto is al gemaakt.']);
        }

        $gamePlayer->update(['cup_photo_path' => ($this->storePhoto)($photo, 'cup-photos')]);

        GameUpdated::dispatch($gamePlayer->game_id);
    }
}
