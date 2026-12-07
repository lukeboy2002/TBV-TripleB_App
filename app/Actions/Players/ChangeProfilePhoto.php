<?php

namespace App\Actions\Players;

use App\Actions\Photos\StorePhoto;
use App\Models\User;
use Illuminate\Http\UploadedFile;

/**
 * Zet een eigen profielfoto. De vorige eigen foto wordt vervangen;
 * de standaardfoto van de site (members/…) blijft altijd staan.
 */
class ChangeProfilePhoto
{
    private const MAX_SIDE_PIXELS = 800;

    public function __construct(
        private StorePhoto $storePhoto,
        private RemoveProfilePhoto $removeProfilePhoto,
    ) {}

    public function __invoke(User $user, UploadedFile $photo): void
    {
        $path = ($this->storePhoto)($photo, User::CUSTOM_PHOTO_DIRECTORY, self::MAX_SIDE_PIXELS);

        ($this->removeProfilePhoto)($user);

        $user->forceFill(['profile_photo_path' => $path])->save();
    }
}
