<?php

namespace App\Actions\Photos;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Slaat een foto op in de storage van de website (disk "tripleb"), zodat de site hem ook toont.
 * Telefoonfoto's worden rechtop gezet en verkleind; formaten die GD niet kan lezen (bijv. HEIC) blijven zoals ze zijn.
 */
class StorePhoto
{
    private const JPEG_QUALITY = 82;

    /**
     * @return string het pad op disk "tripleb"
     */
    public function __invoke(UploadedFile $photo, string $directory, int $maxSidePixels = 1600): string
    {
        $resizedJpeg = $this->resizedJpeg($photo, $maxSidePixels);

        if ($resizedJpeg === null) {
            return (string) $photo->store($directory, 'tripleb');
        }

        $path = $directory.'/'.Str::random(40).'.jpg';
        Storage::disk('tripleb')->put($path, $resizedJpeg);

        return $path;
    }

    /**
     * JPEG-bytes van de rechtop gezette en verkleinde foto, of null als GD het formaat niet kan lezen.
     */
    private function resizedJpeg(UploadedFile $photo, int $maxSidePixels): ?string
    {
        $contents = (string) file_get_contents($photo->getRealPath());
        $image = @imagecreatefromstring($contents);

        if (! $image instanceof GdImage) {
            return null;
        }

        $image = $this->rotateUpright($image, $photo->getRealPath());

        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, $maxSidePixels / max($width, $height));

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
