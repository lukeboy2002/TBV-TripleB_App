<?php

namespace App\Actions\Players;

use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * Verwijdert de eigen profielfoto, zodat de standaardfoto (members/…) weer getoond wordt.
 * Alleen bestanden in de map met eigen foto's worden ooit verwijderd.
 */
class RemoveProfilePhoto
{
    public function __invoke(User $user): void
    {
        $path = $user->profile_photo_path;

        if ($path === null) {
            return;
        }

        $user->forceFill(['profile_photo_path' => null])->save();

        if (str_starts_with($path, User::CUSTOM_PHOTO_DIRECTORY.'/')) {
            Storage::disk('tripleb')->delete($path);
        }
    }
}
