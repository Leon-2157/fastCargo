<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\CargoInspectionPhoto;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CargoPhotoService
{
    public const ALLOWED_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public const MAX_BYTES = 2 * 1024 * 1024;

    public function storeCompressedPhoto(
        UploadedFile $file,
        OpsCargoBooking $booking,
        User $uploader,
        string $stage,
        ?string $shipmentLegId = null,
        ?string $caption = null
    ): CargoInspectionPhoto {
        $mime = strtolower((string) $file->getMimeType());
        if (! in_array($mime, self::ALLOWED_MIMES, true)) {
            throw ValidationException::withMessages([
                'photo' => __('Photo must be JPEG, PNG, or WebP.'),
            ]);
        }

        if (($file->getSize() ?? 0) > self::MAX_BYTES) {
            throw ValidationException::withMessages([
                'photo' => __('Photo size must not exceed 2 MB.'),
            ]);
        }

        $rawBytes = (string) file_get_contents($file->getRealPath());
        [$compressedBytes, $finalMime, $ext] = $this->compressImage($rawBytes, $mime);

        $photoId = Str::uuid()->toString();
        $path = sprintf('cargo-photos/%s/%s.%s', $booking->id, $photoId, $ext);
        Storage::disk('local')->put($path, $compressedBytes);

        return CargoInspectionPhoto::create([
            'id' => $photoId,
            'cargo_booking_id' => $booking->id,
            'shipment_leg_id' => $shipmentLegId,
            'uploaded_by' => $uploader->id,
            'stage' => $stage,
            'storage_path' => $path,
            'mime_type' => $finalMime,
            'size_bytes' => strlen($compressedBytes),
            'caption' => $caption ? mb_substr(trim($caption), 0, 255) : null,
        ]);
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function compressImage(string $rawBytes, string $fallbackMime): array
    {
        if (! function_exists('imagecreatefromstring')) {
            return [$rawBytes, $fallbackMime, $this->extensionForMime($fallbackMime)];
        }

        $src = @imagecreatefromstring($rawBytes);
        if ($src === false) {
            throw ValidationException::withMessages([
                'photo' => __('Unable to decode uploaded image.'),
            ]);
        }

        $width = imagesx($src);
        $height = imagesy($src);
        $target = $src;

        if ($width > 1600 && $height > 0) {
            $newHeight = (int) round(($height / $width) * 1600);
            $resized = imagecreatetruecolor(1600, max(1, $newHeight));
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            imagecopyresampled($resized, $src, 0, 0, 0, 0, 1600, max(1, $newHeight), $width, $height);
            imagedestroy($src);
            $target = $resized;
        }

        ob_start();
        if (function_exists('imagewebp')) {
            imagewebp($target, null, 80);
            $mime = 'image/webp';
            $ext = 'webp';
        } else {
            imagejpeg($target, null, 82);
            $mime = 'image/jpeg';
            $ext = 'jpg';
        }
        $output = (string) ob_get_clean();
        imagedestroy($target);

        if ($output === '') {
            return [$rawBytes, $fallbackMime, $this->extensionForMime($fallbackMime)];
        }

        return [$output, $mime, $ext];
    }

    private function extensionForMime(string $mime): string
    {
        return match ($mime) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };
    }
}
