<?php

namespace App\Actions\Games;

use App\Events\GameUpdated;
use App\Models\GamePlayer;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Slaat de bekerfoto op in de storage van de website (disk "tripleb"), zodat de site hem ook toont.
 * Telefoonfoto's worden rechtop gezet en verkleind tot maximaal 1600 pixels.
 */
class SaveCupPhoto
{
    private const MAX_SIDE_PIXELS = 1600;

    private const JPEG_QUALITY = 82;

    /**
     * @throws ValidationException
     */
    public function __invoke(GamePlayer $gamePlayer, UploadedFile $photo): void
    {
        if (! $gamePlayer->hasWonCup()) {
            throw ValidationException::withMessages(['cupPhoto' => 'Alleen de bekerwinnaar krijgt een foto.']);
        }

        $disk = Storage::disk('tripleb');
        $path = 'cup-photos/'.Str::random(40).'.jpg';
        $resizedJpeg = $this->resizedJpeg($photo);

        if ($resizedJpeg !== null) {
            $disk->put($path, $resizedJpeg);
        } else {
            $path = $photo->store('cup-photos', 'tripleb');
        }

        $previousPath = $gamePlayer->cup_photo_path;
        $gamePlayer->update(['cup_photo_path' => $path]);

        if ($previousPath && $previousPath !== $path) {
            $disk->delete($previousPath);
        }

        GameUpdated::dispatch($gamePlayer->game_id);
    }

    /**
     * JPEG-bytes van de rechtop gezette en verkleinde foto, of null als GD het formaat niet kan lezen (bijv. HEIC).
     */
    private function resizedJpeg(UploadedFile $photo): ?string
    {
        $contents = (string) file_get_contents($photo->getRealPath());
        $image = @imagecreatefromstring($contents);

        if (! $image instanceof GdImage) {
            return null;
        }

        $image = $this->rotateUpright($image, $photo->getRealPath());

        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, self::MAX_SIDE_PIXELS / max($width, $height));

        if ($scale < 1) {
            $image = imagescale($image, (int) round($width * $scale), (int) round($height * $scale)) ?: $image;
        }

        ob_start();
        imagejpeg($image, null, self::JPEG_QUALITY);

        return (string) ob_get_clean();
    }

    /**
     * Telefoons slaan foto's vaak "gedraaid" op met een EXIF-oriëntatie; GD negeert die.
     */
    private function rotateUpright(GdImage $image, string $path): GdImage
    {
        $exif = function_exists('exif_read_data') ? @exif_read_data($path) : false;
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }
}
