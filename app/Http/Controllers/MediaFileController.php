<?php

namespace App\Http\Controllers;

use App\Models\FileTransfer;
use App\Models\newBanner;
use App\Models\newGif;
use App\Models\newPreview;
use App\Models\newSocial;
use App\Models\newVideo;
use App\Support\Media;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * "The guard": serves every preview upload and transfer file, after checking
 * the viewer may see it. The files live outside public/ (App\Support\Media),
 * so this is the only way to them. URLs are unchanged.
 *
 *  - A creative (banner folder / backup, video, companion, social, GIF):
 *    the rule of the preview it belongs to, the same as the viewer page:
 *    a public preview for anyone, a `requires_login` one after login.
 *  - A transfer file: anyone with the link, like the transfer page itself
 *    (share links with expiry come later).
 *  - Anything not owned by a preview or transfer: logged-in users only.
 *
 * Refusals are 404, so strangers cannot tell a file exists. Range requests
 * (video seeking) and caching headers come from BinaryFileResponse.
 */
class MediaFileController extends Controller
{
    public function upload(Request $request, string $path)
    {
        return $this->serve('uploads/'.$path);
    }

    public function transfer(Request $request, string $path)
    {
        return $this->serve('Transfer Files/'.$path);
    }

    private function serve(string $rel): BinaryFileResponse
    {
        $rel = str_replace('\\', '/', rawurldecode($rel));
        abort_if(str_contains($rel, "\0") || in_array('..', explode('/', $rel), true), 404);

        $file = realpath(Media::path($rel));
        abort_unless($file && is_file($file) && str_starts_with($file, realpath(Media::root()).DIRECTORY_SEPARATOR), 404);

        $owner = $this->owner($rel);
        abort_unless($this->allowed($owner), 404);

        $response = response()->file($file, [
            'Content-Type' => $this->typeOf($file),
            'X-Robots-Tag' => 'noindex, nofollow',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        // Public previews and transfers may be cached anywhere; the rest only by this browser.
        $public = $owner['kind'] === 'transfer' || ($owner['kind'] === 'preview' && ! $owner['requires_login']);
        $response->setCache(['max_age' => 3600, $public ? 'public' : 'private' => true]);
        $response->setAutoEtag();

        return $response;
    }

    /**
     * By extension, like a web server. Guessing from the contents gets text
     * formats wrong (CSS comes out as "text/x-asm"), and with nosniff the
     * browser then refuses a banner's stylesheet or script.
     */
    private function typeOf(string $file): string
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

    private function allowed(array $owner): bool
    {
        return match ($owner['kind']) {
            'transfer' => true,
            'preview' => ! $owner['requires_login'] || Auth::check(),
            default => Auth::check(),
        };
    }

    /**
     * What a path belongs to. Cached briefly: one HTML5 banner is a page plus
     * its scripts and images, each a request for the same folder.
     *
     * @return array{kind: 'preview'|'transfer'|'none', requires_login?: bool}
     */
    private function owner(string $rel): array
    {
        $parts = explode('/', $rel);
        $key = match (true) {
            $parts[0] === 'Transfer Files' => 'Transfer Files/'.($parts[1] ?? ''),
            ($parts[1] ?? '') === 'banners' && ($parts[2] ?? '') !== 'backups' => 'uploads/banners/'.($parts[2] ?? ''),
            default => $rel,
        };

        return Cache::remember('media-owner:'.sha1($key), 300, function () use ($rel, $parts) {
            if ($parts[0] === 'Transfer Files') {
                $exists = FileTransfer::where('slug', $parts[1] ?? '')->exists()
                    || FileTransfer::where('file_path', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $rel).'%')->exists();

                return ['kind' => $exists ? 'transfer' : 'none'];
            }

            $asset = match ($parts[1] ?? '') {
                'banners' => ($parts[2] ?? '') === 'backups'
                    ? newBanner::where('backup_path', $rel)->first()
                    : newBanner::where('path', 'uploads/banners/'.($parts[2] ?? '').'/')->first(),
                'videos' => newVideo::where('path', $rel)->orWhere('companion_banner_path', $rel)->first(),
                'socials' => newSocial::where('path', $rel)->first(),
                'gifs' => newGif::where('path', $rel)->first(),
                default => null,
            };
            $preview = $asset ? $this->previewOf($asset) : null;

            return $preview ? ['kind' => 'preview', 'requires_login' => (bool) $preview->requires_login] : ['kind' => 'none'];
        });
    }

    private function previewOf($asset): ?newPreview
    {
        $previewId = \DB::table('new_versions')
            ->join('new_feedback_sets', 'new_feedback_sets.id', '=', 'new_versions.feedback_set_id')
            ->join('new_feedback', 'new_feedback.id', '=', 'new_feedback_sets.feedback_id')
            ->join('new_categories', 'new_categories.id', '=', 'new_feedback.category_id')
            ->where('new_versions.id', $asset->version_id)
            ->value('new_categories.preview_id');

        return $previewId ? newPreview::find($previewId, ['id', 'requires_login']) : null;
    }
}
