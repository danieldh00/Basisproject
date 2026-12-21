<?php

namespace App\Domains\Report;

use GdImage;

/**
 * Turns an uploaded image (base64 from MCP) into a safe copy (ADR 0028). The type is read from the bytes, never from a
 * name or a claimed MIME type: only PNG, JPEG and WebP. Size and dimensions are bounded before decoding the pixels,
 * and the image is re-encoded with gd, which drops EXIF and any other metadata or trailing bytes.
 */
final class ReportImage
{
    public const int MAX_BYTES = 5 * 1024 * 1024;

    /**
     * Longest side and total pixels: a small PNG can still decode into gigabytes. gd keeps ~4 bytes per pixel, so 16 MP is
     * ~64 MB and stays well within the memory_limit of 256M (ops/docker/app/php.ini); plenty for screenshots.
     */
    public const int MAX_SIDE = 8000;

    public const int MAX_PIXELS = 16_000_000;

    /** Smaller means a crop of a few lines: no URL bar, menu or context for the builder. */
    public const int MIN_WIDTH = 600;

    public const int MIN_HEIGHT = 300;

    private const array TYPES = [
        IMAGETYPE_PNG => 'image/png',
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_WEBP => 'image/webp',
    ];

    /**
     * @param  bool  $screenshot  also demand a full-size, full colour screenshot (reports only; wine and recipe photos can be small)
     * @return array{mime: string, width: int, height: int, size: int, content: string}|string the clean image (content is
     *                                                                                         base64), or an error key
     */
    public static function fromBase64(string $base64, bool $screenshot = false): array|string
    {
        // Allow a data: prefix, which some clients add.
        $base64 = preg_replace('/^data:image\/[a-z]+;base64,/i', '', trim($base64)) ?? '';
        if ($base64 === '' || strlen($base64) > (int) ceil(self::MAX_BYTES / 3) * 4 + 8) {
            return strlen($base64) === 0 ? 'image_invalid' : 'image_too_large';
        }
        $bytes = base64_decode($base64, true);
        if ($bytes === false || $bytes === '') {
            return 'image_invalid';
        }
        if (strlen($bytes) > self::MAX_BYTES) {
            return 'image_too_large';
        }

        $info = @getimagesizefromstring($bytes);
        if ($info === false || ! isset(self::TYPES[$info[2]])) {
            return 'image_type';
        }
        [$width, $height] = $info;
        if ($width < 1 || $height < 1 || $width > self::MAX_SIDE || $height > self::MAX_SIDE || $width * $height > self::MAX_PIXELS) {
            return 'image_dimensions';
        }

        if ($screenshot && ($width < self::MIN_WIDTH || $height < self::MIN_HEIGHT)) {
            return 'image_too_small';
        }
        // Greyscale or palette (dithered, grainy) files are not a full colour screenshot. PNG colour type is byte 25.
        $pngColour = $info[2] === IMAGETYPE_PNG ? ord($bytes[25] ?? "\x02") : null;
        if ($screenshot && (in_array($pngColour, [0, 3, 4], true) || ($info[2] === IMAGETYPE_JPEG && ($info['channels'] ?? 3) === 1))) {
            return 'image_colour';
        }

        // Re-encoding drops EXIF, including Orientation: a phone photo rotated only via EXIF arrives sideways.
        // Accepted on purpose (screenshots, no exif extension); see ADR 0028.
        $image = @imagecreatefromstring($bytes);
        if (! $image instanceof GdImage) {
            return 'image_invalid';
        }
        $mime = self::TYPES[$info[2]];
        $clean = self::encode($image, $mime);
        if ($clean === null || strlen($clean) > self::MAX_BYTES) {
            return $clean === null ? 'image_invalid' : 'image_too_large';
        }

        return ['mime' => $mime, 'width' => $width, 'height' => $height, 'size' => strlen($clean), 'content' => base64_encode($clean)];
    }

    private static function encode(GdImage $image, string $mime): ?string
    {
        ob_start();
        $ok = match ($mime) {
            'image/png' => self::png($image),
            'image/jpeg' => imagejpeg($image, null, 90),
            default => imagewebp($image, null, 90),
        };
        $data = ob_get_clean();

        return $ok && is_string($data) && $data !== '' ? $data : null;
    }

    private static function png(GdImage $image): bool
    {
        imagesavealpha($image, true);

        return imagepng($image, null, 6);
    }
}
