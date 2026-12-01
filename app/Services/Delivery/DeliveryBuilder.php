<?php

namespace App\Services\Delivery;

use App\Models\FileTransfer;
use App\Models\FileTransferItem;
use App\Models\newFeedback;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Builds a client delivery (file transfer) from the files already uploaded to
 * a preview round. Nothing is uploaded twice: HTML5 banners are re-zipped from
 * their stored folder, other creatives are copied; only banner backup images
 * are added by hand.
 *
 * Names:  {Preview}_{Version?}_{Set?}_{W}x{H}.{ext}   e.g.
 *         Talpa - Summer Ending Soon 25-26 → Talpa_-_Summer_Ending_Soon_25-26_300x250.zip
 *         Backups: backup_300x250.jpg. Version / Set names are added only when
 *         asked for and only when the team named them.
 * Bundles: the client gets "mother" zips. One Version in the round →
 *          {Preview}_All.zip; several → one {Preview}_{Version}.zip each
 *          (unnamed: {Preview}_Version_A.zip). Inside: a folder with the same
 *          name, then a folder per Set (only when the Version has more than
 *          one; unnamed "Set 1"; folder names keep spaces), then the files.
 */
class DeliveryBuilder
{
    private const REL = ['banner' => 'banners', 'gif' => 'gifs', 'video' => 'videos', 'social' => 'socials'];

    /** "Talpa - Summer Ending Soon 25-26" → "Talpa_-_Summer_Ending_Soon_25-26". */
    public static function clean(string $s): string
    {
        $s = preg_replace('/\s+/u', '_', trim($s));
        $s = preg_replace('/[^\p{L}\p{N}_.\-]+/u', '', $s);

        return trim(preg_replace('/_{2,}/', '_', $s), '_.') ?: 'Untitled';
    }

    /** Folder names stay readable ("Version B", "Retail"); only unsafe characters go. */
    public static function folder(string $s): string
    {
        $s = trim(preg_replace('#[\\\\/:*?"<>|]+#u', '', $s));

        return trim(preg_replace('/\s{2,}/u', ' ', $s), ' .') ?: 'Untitled';
    }

    /**
     * What the delivery will contain, without touching any file.
     *
     * @return array{root:string,type:?string,items:list<array>,missingBackups:list<array>}
     */
    public function plan(newFeedback $round, bool $withVersion = false, bool $withSet = false): array
    {
        $category = $round->category()->with('preview')->first();
        $type = (string) $category?->type;
        $rel = self::REL[$type] ?? null;
        $root = self::clean((string) $category?->preview?->name);

        $round->load($rel ? ["feedbackSets.versions.$rel".($type === 'social' ? '' : '.size')] : ['feedbackSets.versions']);
        $versions = $round->feedbackSets->sortBy('id')->values();

        $items = [];
        $missing = [];
        $pos = 0;
        foreach ($versions as $vi => $version) {
            $bundle = $root.'_'.($versions->count() > 1 ? self::clean($version->name ?: 'Version '.chr(65 + $vi % 26)) : 'All');
            $sets = $version->versions->sortBy('id')->values();
            foreach ($sets as $si => $set) {
                $folder = $sets->count() > 1 ? self::folder($set->name ?: 'Set '.($si + 1)) : '';
                $used = [];
                $unique = function (string $name) use (&$used): string {
                    $base = pathinfo($name, PATHINFO_FILENAME);
                    $ext = pathinfo($name, PATHINFO_EXTENSION);
                    $out = $name;
                    for ($n = 2; isset($used[mb_strtolower($out)]); $n++) {
                        $out = "{$base}_{$n}".($ext !== '' ? ".{$ext}" : '');
                    }
                    $used[mb_strtolower($out)] = true;

                    return $out;
                };

                foreach (($rel ? $set->{$rel}->sortBy('position') : []) as $asset) {
                    $w = $type === 'social' ? $asset->width : $asset->size?->width;
                    $h = $type === 'social' ? $asset->height : $asset->size?->height;
                    $dims = $w && $h ? "{$w}x{$h}" : null;

                    $parts = [$root];
                    if ($withVersion && $version->name) $parts[] = self::clean($version->name);
                    if ($withSet && $set->name) $parts[] = self::clean($set->name);
                    if ($dims) $parts[] = $dims;
                    $ext = $type === 'banner' ? 'zip' : (strtolower(pathinfo((string) $asset->path, PATHINFO_EXTENSION)) ?: 'bin');

                    $items[] = [
                        'bundle' => $bundle, 'folder' => $folder, 'name' => $unique(implode('_', $parts).'.'.$ext), 'kind' => 'main',
                        'source_type' => $type, 'source_id' => $asset->id, 'from' => rtrim((string) $asset->path, '/'),
                        'zip' => $type === 'banner', 'position' => $pos++,
                    ];

                    if ($type === 'banner') {
                        if ($asset->backup_path) {
                            $bext = strtolower(pathinfo($asset->backup_path, PATHINFO_EXTENSION)) ?: 'jpg';
                            $items[] = [
                                'bundle' => $bundle, 'folder' => $folder, 'name' => $unique('backup_'.($dims ?? 'banner').'.'.$bext), 'kind' => 'backup',
                                'source_type' => 'banner', 'source_id' => $asset->id, 'from' => $asset->backup_path,
                                'zip' => false, 'position' => $pos++,
                            ];
                        } else {
                            $missing[] = ['id' => $asset->id, 'size' => $dims, 'bundle' => $bundle, 'folder' => $folder, 'bundle' => $bundle];
                        }
                    }

                    if ($type === 'video' && $asset->companion_banner_path) {
                        $cext = strtolower(pathinfo($asset->companion_banner_path, PATHINFO_EXTENSION)) ?: 'jpg';
                        $items[] = [
                            'bundle' => $bundle, 'folder' => $folder, 'name' => $unique(implode('_', $parts).'_companion.'.$cext), 'kind' => 'companion',
                            'source_type' => 'video', 'source_id' => $asset->id, 'from' => $asset->companion_banner_path,
                            'zip' => false, 'position' => $pos++,
                        ];
                    }
                }
            }
        }

        return [
            'root' => $root, 'type' => $type ?: null, 'items' => $items, 'missingBackups' => $missing,
            'bundles' => array_values(array_unique(array_column($items, 'bundle'))),
        ];
    }

    /** Create the transfer: write every file under "Transfer Files/{slug}/…" and record it. */
    public function build(newFeedback $round, bool $withVersion, bool $withSet, int $userId, string $name, ?string $client): FileTransfer
    {
        $plan = $this->plan($round, $withVersion, $withSet);
        if ($plan['missingBackups']) {
            throw new RuntimeException('Every HTML5 banner needs a backup image before the transfer can be created.');
        }
        if (! $plan['items']) {
            throw new RuntimeException('This round has no creatives to deliver.');
        }

        $slug = Str::uuid()->toString();
        $base = 'Transfer Files/'.$slug;
        $stage = storage_path('app/delivery-tmp/'.$slug);

        try {
            // 1. assemble every file under {stage}/{bundle}/{bundle}/{set}/{name}
            foreach ($plan['items'] as $item) {
                $target = $stage.'/'.$item['bundle'].'/'.$item['bundle'].'/'.($item['folder'] !== '' ? $item['folder'].'/' : '').$item['name'];
                File::ensureDirectoryExists(dirname($target));
                $source = \App\Support\Media::path($item['from']);
                if ($item['zip']) {
                    self::zipFolder($source, $target);
                } else {
                    if (! is_file($source)) throw new RuntimeException("Missing file for {$item['name']}.");
                    File::copy($source, $target);
                }
            }

            // 2. one mother zip per bundle
            File::ensureDirectoryExists(\App\Support\Media::path($base));
            $bundles = [];
            foreach ($plan['bundles'] as $i => $bundle) {
                $rel = $base.'/'.$bundle.'.zip';
                self::zipFolder($stage.'/'.$bundle, \App\Support\Media::path($rel));
                $bundles[] = ['name' => $bundle.'.zip', 'path' => $rel, 'size' => (int) filesize(\App\Support\Media::path($rel)), 'position' => $i];
            }

            return DB::transaction(function () use ($plan, $bundles, $round, $slug, $userId, $name, $client, $withVersion, $withSet) {
                $transfer = FileTransfer::create([
                    'slug' => $slug,
                    'name' => $name,
                    'client' => (string) $client,
                    'user_id' => $userId,
                    'preview_id' => $round->category->preview_id,
                    'feedback_id' => $round->id,
                    'file_path' => implode(',', array_column($bundles, 'path')),
                    'options' => [
                        'version_name' => $withVersion, 'set_name' => $withSet, 'root' => $plan['root'],
                        // what is inside each mother zip
                        'contents' => array_map(fn ($i) => array_intersect_key($i, array_flip(['bundle', 'folder', 'name', 'kind', 'source_type', 'source_id'])), $plan['items']),
                    ],
                ]);
                foreach ($bundles as $b) {
                    FileTransferItem::create([
                        'file_transfer_id' => $transfer->id, 'folder' => '', 'name' => $b['name'], 'path' => $b['path'],
                        'kind' => 'bundle', 'size' => $b['size'], 'position' => $b['position'],
                    ]);
                }

                return $transfer;
            });
        } catch (\Throwable $e) {
            File::deleteDirectory(\App\Support\Media::path($base));
            throw $e;
        } finally {
            File::deleteDirectory($stage);
        }
    }

    /** Zip a banner's stored folder (its files at the zip's root, like the original upload). */
    public static function zipFolder(string $dir, string $target): void
    {
        if (! is_dir($dir)) throw new RuntimeException('A banner folder is missing on the server.');
        $zip = new ZipArchive();
        if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create a banner zip.');
        }
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $local = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($dir))), '/');
            if (str_contains($local, '__MACOSX') || basename($local) === '.DS_Store' || str_starts_with(basename($local), '._')) continue;
            if ($file->isFile()) $zip->addFile($file->getPathname(), $local);
        }
        $zip->close();
    }
}
