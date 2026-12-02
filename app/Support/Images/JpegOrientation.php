<?php

namespace App\Support\Images;

/**
 * Reads the EXIF Orientation tag (0x0112) of a JPEG without the exif
 * extension, so a photo can be turned upright before it is re-encoded
 * (re-encoding drops all metadata, including the tag).
 *
 * Returns 1 (upright / unknown) when the file has no readable tag.
 */
final class JpegOrientation
{
    private const SCAN_BYTES = 131072;

    public static function read(string $path): int
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return 1;
        }

        $data = (string) fread($handle, self::SCAN_BYTES);
        fclose($handle);

        if (! str_starts_with($data, "\xFF\xD8")) {
            return 1;
        }

        $offset = 2;
        $length = strlen($data);

        while ($offset + 4 <= $length) {
            if ($data[$offset] !== "\xFF") {
                return 1;
            }

            $marker = ord($data[$offset + 1]);
            $segmentLength = unpack('n', substr($data, $offset + 2, 2))[1];

            if ($marker === 0xDA || $segmentLength < 2) {
                return 1; // start of scan: no APP1 before the image data
            }

            if ($marker === 0xE1 && substr($data, $offset + 4, 6) === "Exif\0\0") {
                return self::fromTiff(substr($data, $offset + 10, $segmentLength - 8));
            }

            $offset += 2 + $segmentLength;
        }

        return 1;
    }

    private static function fromTiff(string $tiff): int
    {
        if (strlen($tiff) < 8) {
            return 1;
        }

        $order = substr($tiff, 0, 2);
        if ($order !== 'II' && $order !== 'MM') {
            return 1;
        }

        $short = $order === 'II' ? 'v' : 'n';
        $long = $order === 'II' ? 'V' : 'N';

        $ifd = unpack($long, substr($tiff, 4, 4))[1];
        if ($ifd + 2 > strlen($tiff)) {
            return 1;
        }

        $entries = unpack($short, substr($tiff, $ifd, 2))[1];
        for ($i = 0; $i < $entries; $i++) {
            $entry = $ifd + 2 + $i * 12;
            if ($entry + 12 > strlen($tiff)) {
                return 1;
            }

            if (unpack($short, substr($tiff, $entry, 2))[1] === 0x0112) {
                $value = unpack($short, substr($tiff, $entry + 8, 2))[1];

                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }

        return 1;
    }
}
