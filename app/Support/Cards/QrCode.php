<?php

namespace App\Support\Cards;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\SvgWriter;
use Endroid\QrCode\Writer\WriterInterface;

/**
 * QR images as data URIs (decision T-05: endroid/qr-code). SVG for web pages,
 * PNG for PDFs. Nothing is written to disk and no remote service is used.
 */
final class QrCode
{
    public static function svg(string $data): string
    {
        return self::build($data, new SvgWriter);
    }

    public static function png(string $data): string
    {
        return self::build($data, new PngWriter);
    }

    private static function build(string $data, WriterInterface $writer): string
    {
        return (new Builder(
            writer: $writer,
            data: $data,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: 240,
            margin: 8,
        ))->build()->getDataUri();
    }
}
