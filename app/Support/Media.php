<?php

namespace App\Support;

/**
 * Where preview uploads live: outside public/, so the web server cannot hand
 * them out. Every file is served by App\Http\Controllers\MediaFileController,
 * which checks the viewer may see the preview it belongs to.
 *
 * Stored paths and URLs are unchanged ("uploads/banners/…", "Transfer
 * Files/…"); only the folder on disk moved. Use Media::path() wherever
 * public_path() was used for these files.
 *
 * Moved: uploads/{banners,gifs,socials,videos} and "Transfer Files".
 * Still public on purpose: logos/, the Media Library, support tickets.
 */
class Media
{
    /** The top folders served through the access check. */
    public const PREFIXES = ['uploads/banners', 'uploads/gifs', 'uploads/socials', 'uploads/videos', 'Transfer Files'];

    public static function root(): string
    {
        // MEDIA_ROOT (relative to the project) lets tests use their own folder.
        $custom = env('MEDIA_ROOT');

        return $custom ? base_path($custom) : storage_path('app/private/media');
    }

    /** Absolute path for a stored relative path ("uploads/videos/x.mp4"). */
    public static function path(string $relative = ''): string
    {
        $relative = ltrim(str_replace('\\', '/', $relative), '/');

        return $relative === '' ? self::root() : self::root().'/'.$relative;
    }

    /**
     * By extension, like a web server. Guessing from the contents gets text
     * formats wrong (CSS comes out as "text/x-asm"), and with nosniff the
     * browser then refuses a banner's stylesheet or script.
     */
    public static function contentType(string $file): string
    {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $known = [
            'html' => 'text/html; charset=utf-8', 'htm' => 'text/html; charset=utf-8',
            'css' => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8', 'mjs' => 'text/javascript; charset=utf-8',
            'json' => 'application/json', 'txt' => 'text/plain; charset=utf-8', 'xml' => 'application/xml',
            'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif', 'webp' => 'image/webp', 'avif' => 'image/avif', 'ico' => 'image/x-icon', 'bmp' => 'image/bmp',
            'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mov' => 'video/quicktime', 'm4v' => 'video/mp4', 'ogv' => 'video/ogg',
            'mp3' => 'audio/mpeg', 'wav' => 'audio/wav', 'ogg' => 'audio/ogg',
            'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'otf' => 'font/otf', 'eot' => 'application/vnd.ms-fontobject',
            'zip' => 'application/zip', 'pdf' => 'application/pdf',
        ];

        return $known[$ext]
            ?? (\Symfony\Component\Mime\MimeTypes::getDefault()->getMimeTypes($ext)[0] ?? 'application/octet-stream');
    }
}
