<?php

namespace App\Services\Files;

use App\Models\FileUpload;
use App\Models\User;
use App\Support\Images\JpegOrientation;
use finfo;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Private document storage (CLAUDE.md: private disk only, streamed through
 * authorized controllers).
 *
 *  - The type is sniffed from the file content (finfo); the client's MIME
 *    type and extension are never trusted. Images must decode; PDFs must
 *    start with the PDF signature.
 *  - Files get a random name (UUIDv4) under {purpose}/{YYYY}/{MM}/; the
 *    original name is kept only as metadata.
 *  - Photos can be re-encoded: this strips all metadata (EXIF location,
 *    camera data) and anything appended to the image, after turning the
 *    picture upright.
 *  - Responses carry nosniff, no-store and a locked-down CSP.
 */
final class PrivateFileStore
{
    public const DISK = 'private';

    /** Sniffed MIME type → extension of the stored file. */
    private const EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/pdf' => 'pdf',
    ];

    /**
     * @param  list<string>  $allowedMimeTypes
     * @param  array{max_width?: int, max_height?: int}  $limits
     *
     * @throws UploadRejected
     */
    public function store(UploadedFile $file, string $purpose, ?User $uploader, array $allowedMimeTypes, array $limits = [], bool $reencodeImage = false): FileUpload
    {
        $source = $file->getRealPath();
        if (! is_string($source) || ! is_file($source)) {
            throw new UploadRejected('membership.upload.errors.unreadable');
        }

        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($source);
        if (! in_array($mime, $allowedMimeTypes, true) || ! isset(self::EXTENSIONS[$mime])) {
            throw new UploadRejected('membership.upload.errors.type');
        }

        $metadata = [];
        $temporary = null;

        if (str_starts_with($mime, 'image/')) {
            $size = @getimagesize($source);
            if ($size === false || $size['mime'] !== $mime) {
                throw new UploadRejected('membership.upload.errors.type');
            }
            if ($size[0] > ($limits['max_width'] ?? PHP_INT_MAX) || $size[1] > ($limits['max_height'] ?? PHP_INT_MAX)) {
                throw new UploadRejected('membership.upload.errors.dimensions');
            }

            if ($reencodeImage) {
                [$temporary, $width, $height] = $this->reencode($source, $mime);
                $source = $temporary;
                $metadata = ['width' => $width, 'height' => $height, 'reencoded' => true];
            } else {
                $metadata = ['width' => $size[0], 'height' => $size[1]];
            }
        } elseif ($mime === 'application/pdf' && ! $this->startsWith($source, '%PDF-')) {
            throw new UploadRejected('membership.upload.errors.type');
        }

        try {
            $uuid = (string) Str::uuid();
            $path = $purpose.'/'.now()->format('Y/m').'/'.$uuid.'.'.self::EXTENSIONS[$mime];

            $stream = fopen($source, 'rb');
            Storage::disk(self::DISK)->writeStream($path, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }

            $upload = (new FileUpload)->forceFill([
                'uuid' => $uuid,
                'disk' => self::DISK,
                'path' => $path,
                'original_name' => self::safeOriginalName((string) $file->getClientOriginalName(), self::EXTENSIONS[$mime]),
                'mime_type' => $mime,
                'size_bytes' => (int) filesize($source),
                'sha256' => (string) hash_file('sha256', $source),
                'purpose' => $purpose,
                'uploaded_by_user_id' => $uploader?->getKey(),
                'metadata' => $metadata === [] ? null : $metadata,
            ]);
            $upload->save();

            return $upload;
        } finally {
            if ($temporary !== null) {
                @unlink($temporary);
            }
        }
    }

    /**
     * Stream a stored file: images inline, PDFs as a download (they are never
     * rendered in the application's origin). Never sniffed, never cached.
     */
    public function response(FileUpload $upload, bool $download = false): StreamedResponse
    {
        $inline = ! $download && str_starts_with($upload->mime_type, 'image/');

        return Storage::disk($upload->disk)->response($upload->path, $upload->original_name, [
            'Content-Type' => $upload->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; sandbox",
            'Referrer-Policy' => 'no-referrer',
        ], $inline ? 'inline' : 'attachment');
    }

    /**
     * Decode, turn upright, and write a fresh image without metadata.
     *
     * @return array{0: string, 1: int, 2: int} temporary path, width, height
     *
     * @throws UploadRejected
     */
    private function reencode(string $source, string $mime): array
    {
        $image = $mime === 'image/jpeg' ? @imagecreatefromjpeg($source) : @imagecreatefrompng($source);
        if (! $image instanceof GdImage) {
            throw new UploadRejected('membership.upload.errors.type');
        }

        if ($mime === 'image/jpeg') {
            $image = $this->orient($image, JpegOrientation::read($source));
        }

        $temporary = tempnam(sys_get_temp_dir(), 'eams-img-');
        if ($temporary === false) {
            throw new UploadRejected('membership.upload.errors.unreadable');
        }

        if ($mime === 'image/png') {
            imagesavealpha($image, true);
            $written = imagepng($image, $temporary, 6);
        } else {
            $written = imagejpeg($image, $temporary, 90);
        }

        $width = imagesx($image);
        $height = imagesy($image);
        imagedestroy($image);

        if (! $written) {
            @unlink($temporary);
            throw new UploadRejected('membership.upload.errors.unreadable');
        }

        return [$temporary, $width, $height];
    }

    /**
     * EXIF orientation 1–8 → upright (GD rotates counter-clockwise).
     */
    private function orient(GdImage $image, int $orientation): GdImage
    {
        $rotate = fn (GdImage $img, int $angle): GdImage => imagerotate($img, $angle, 0) ?: $img;

        switch ($orientation) {
            case 2:
                imageflip($image, IMG_FLIP_HORIZONTAL);
                break;
            case 3:
                $image = $rotate($image, 180);
                break;
            case 4:
                imageflip($image, IMG_FLIP_VERTICAL);
                break;
            case 5:
                $image = $rotate($image, 270);
                imageflip($image, IMG_FLIP_HORIZONTAL);
                break;
            case 6:
                $image = $rotate($image, 270);
                break;
            case 7:
                $image = $rotate($image, 90);
                imageflip($image, IMG_FLIP_HORIZONTAL);
                break;
            case 8:
                $image = $rotate($image, 90);
                break;
        }

        return $image;
    }

    private function startsWith(string $path, string $signature): bool
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        $head = (string) fread($handle, strlen($signature));
        fclose($handle);

        return $head === $signature;
    }

    /**
     * Keep the client's file name for display only: no path, no control
     * characters, at most 200 characters, with the real extension.
     */
    private static function safeOriginalName(string $name, string $extension): string
    {
        $base = pathinfo(str_replace('\\', '/', $name), PATHINFO_FILENAME);
        $base = (string) preg_replace('/[\p{Cc}\/:*?"<>|]+/u', '', $base);
        $base = trim(mb_substr($base, 0, 200)) ?: 'document';

        return $base.'.'.$extension;
    }
}
