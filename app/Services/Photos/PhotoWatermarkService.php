<?php

namespace App\Services\Photos;

use App\Models\Proposal;
use App\Models\SeekerPhoto;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class PhotoWatermarkService
{
    /**
     * Renders a per-viewer watermarked JPEG copy from the privately stored original.
     * The raw original bytes are never returned directly to any client.
     *
     * @return array{bytes: string, mime_type: string, watermark_tag: string}
     */
    public function renderForViewer(SeekerPhoto $photo, Proposal $proposal, User $viewer): array
    {
        $raw = Storage::disk($photo->storage_disk)->get($photo->original_path);
        if ($raw === null) {
            throw new RuntimeException('Private photo file could not be read.');
        }

        $image = @imagecreatefromstring($raw);
        if ($image === false) {
            throw new RuntimeException('Stored photo could not be decoded for watermarking.');
        }

        try {
            $width = imagesx($image);
            $height = imagesy($image);

            $watermarkTag = sprintf(
                'NIKAH-V%d-P%d-%s',
                $viewer->id,
                $proposal->id,
                substr(hash_hmac('sha256', "{$viewer->id}:{$proposal->id}:{$photo->id}", (string) config('app.key')), 0, 10),
            );

            $label = "PRIVATE | {$watermarkTag} | ".now()->utc()->format('Y-m-d H:i').'Z';

            // Semi-transparent white & dark shadow text tiled across the image.
            $shadowColor = imagecolorallocatealpha($image, 0, 0, 0, 65);
            $textColor = imagecolorallocatealpha($image, 255, 255, 255, 55);

            $font = 3;
            $stepY = max(48, (int) floor($height / 4));
            $stepX = max(180, (int) floor($width / 2));

            for ($y = 16; $y < $height; $y += $stepY) {
                for ($x = 12; $x < $width; $x += $stepX) {
                    if ($shadowColor !== false) {
                        imagestring($image, $font, $x + 1, $y + 1, $label, $shadowColor);
                    }
                    if ($textColor !== false) {
                        imagestring($image, $font, $x, $y, $label, $textColor);
                    }
                }
            }

            ob_start();
            imagejpeg($image, null, 85);
            $watermarkedBytes = (string) ob_get_clean();

            return [
                'bytes' => $watermarkedBytes,
                'mime_type' => 'image/jpeg',
                'watermark_tag' => $watermarkTag,
            ];
        } finally {
            imagedestroy($image);
        }
    }
}
