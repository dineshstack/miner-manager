<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Turns an untrusted upload into a fresh image file that the server generated itself.
 *
 * "A PHP file renamed to .jpg must never be able to run." Each layer below would stop it
 * on its own; together they also stop the variants (polyglots, .htaccess, path-info tricks):
 *
 *  1. The type is decided from the bytes (getimagesize), never from the file name
 *     or the Content-Type the browser sent.
 *  2. The image is fully decoded by GD. PHP, HTML, SVG or any other text can't be decoded.
 *  3. The pixels are cropped, resampled and re-encoded into a brand-new file. EXIF/GPS,
 *     comments and anything appended after the image data are not carried over, which
 *     neutralises polyglots (a real JPEG with PHP code appended or hidden in metadata).
 *  4. The file name and extension are chosen here: a random UUID plus our own extension.
 *  5. The file goes to the private disk (storage/app/private), outside the web root, so
 *     the web server never executes it. AvatarController streams it back with a fixed
 *     Content-Type and X-Content-Type-Options: nosniff.
 *
 * And at the server level (deploy/nginx.conf) PHP-FPM only ever runs public/index.php.
 */
final class AvatarProcessor
{
    public const DISK = 'local';

    public const DIRECTORY = 'avatars';

    public const OUTPUT_SIZE = 512;

    /** Decompression-bomb guard: checked from the header, before decoding anything. */
    public const MAX_SOURCE_PIXELS = 4096 * 4096;

    /** Accepted source type => extension we write. */
    private const FORMATS = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'png',
    ];

    /**
     * @return string the path of the stored file on the private disk
     *
     * @throws ValidationException if the upload is not a real JPEG, PNG or WebP image
     */
    public function store(UploadedFile $file): string
    {
        $sourcePath = $file->getRealPath();

        if (! $file->isValid() || $sourcePath === false || ! is_readable($sourcePath)) {
            throw $this->invalid();
        }

        // 1. Sniff the real type from the file's bytes.
        $info = @getimagesize($sourcePath);

        if ($info === false || ! isset(self::FORMATS[$info[2]])) {
            throw $this->invalid();
        }

        [$width, $height, $type] = $info;

        if ($width < 1 || $height < 1 || $width * $height > self::MAX_SOURCE_PIXELS) {
            throw $this->invalid('The image is too large. The maximum is 4096 × 4096 pixels.');
        }

        // 2. Decode it. Anything that isn't really an image fails here.
        $source = @imagecreatefromstring((string) file_get_contents($sourcePath));

        if (! $source instanceof GdImage) {
            throw $this->invalid();
        }

        // 3. Re-encode fresh pixels into a new file.
        $extension = self::FORMATS[$type];
        $bytes = $this->encode($this->squareCrop($source, $width, $height), $extension);

        // 4 + 5. Our own random name, on the private disk.
        $storedPath = self::DIRECTORY.'/'.Str::uuid().'.'.$extension;

        if (! Storage::disk(self::DISK)->put($storedPath, $bytes)) {
            throw new RuntimeException('Could not store the avatar.');
        }

        return $storedPath;
    }

    public static function contentTypeFor(string $path): string
    {
        return str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg';
    }

    private function squareCrop(GdImage $source, int $width, int $height): GdImage
    {
        $side = min($width, $height);

        $canvas = imagecreatetruecolor(self::OUTPUT_SIZE, self::OUTPUT_SIZE);

        if ($canvas === false) {
            throw new RuntimeException('Could not allocate the avatar image.');
        }

        // Keep transparency for PNG output.
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, (int) imagecolorallocatealpha($canvas, 0, 0, 0, 127));

        imagecopyresampled(
            $canvas, $source,
            0, 0,
            intdiv($width - $side, 2), intdiv($height - $side, 2),
            self::OUTPUT_SIZE, self::OUTPUT_SIZE,
            $side, $side,
        );

        return $canvas;
    }

    private function encode(GdImage $image, string $extension): string
    {
        ob_start();

        $encoded = $extension === 'jpg'
            ? imagejpeg($image, null, 85)
            : imagepng($image, null, 6);

        $bytes = (string) ob_get_clean();

        if (! $encoded || $bytes === '') {
            throw new RuntimeException('Could not encode the avatar.');
        }

        return $bytes;
    }

    private function invalid(string $message = 'The avatar must be a JPEG, PNG or WebP image.'): ValidationException
    {
        return ValidationException::withMessages(['avatar' => $message]);
    }
}
