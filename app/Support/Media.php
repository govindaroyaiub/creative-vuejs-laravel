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
}
