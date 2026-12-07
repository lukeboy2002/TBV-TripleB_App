<?php

namespace App\Actions\Games;

use App\Actions\Photos\StorePhoto;
use App\Events\GameUpdated;
use App\Models\GamePlayer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Slaat de bekerfoto op in de storage van de website, zodat de site hem ook toont.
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

        $path = ($this->storePhoto)($photo, 'cup-photos');

        $previousPath = $gamePlayer->cup_photo_path;
        $gamePlayer->update(['cup_photo_path' => $path]);

        if ($previousPath && $previousPath !== $path) {
            Storage::disk('tripleb')->delete($previousPath);
        }

        GameUpdated::dispatch($gamePlayer->game_id);
    }
}
