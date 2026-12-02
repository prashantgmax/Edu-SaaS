<?php

namespace App\Support\Pdf;

/**
 * Local asset URLs for PDF templates (fonts, logo). DomPDF may only read
 * from its chroot folders (config/dompdf.php); remote URLs are disabled.
 */
final class PdfAssets
{
    public static function font(string $file): string
    {
        return self::fileUrl(resource_path('fonts/'.basename($file)));
    }

    /**
     * DomPDF strips "file://" and passes the rest to realpath(), so a Windows
     * path must be "file://C:/..." (not "file:///C:/..."), and a POSIX path
     * "file:///var/...".
     */
    public static function fileUrl(string $absolutePath): string
    {
        return 'file://'.str_replace('\\', '/', $absolutePath);
    }
}
