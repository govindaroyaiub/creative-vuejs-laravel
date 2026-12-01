<?php

namespace App\Console\Commands;

use App\Support\Media;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Moves preview uploads and transfer files from public/ to the private media
 * folder (App\Support\Media), where only MediaFileController can serve them.
 * Stored paths and URLs do not change. --back moves them back out again.
 *
 *   php artisan media:move-to-storage --dry-run
 *   php artisan media:move-to-storage
 */
class MoveMediaToStorage extends Command
{
    protected $signature = 'media:move-to-storage {--dry-run : Only report what would move} {--back : Move the files back to public/}';

    protected $description = 'Move preview uploads and transfer files out of public/ (or back with --back)';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $back = (bool) $this->option('back');
        $rows = [];
        $moved = 0;

        foreach (Media::PREFIXES as $prefix) {
            [$from, $to] = $back ? [Media::path($prefix), public_path($prefix)] : [public_path($prefix), Media::path($prefix)];
            if (! is_dir($from)) {
                $rows[] = [$prefix, 0, '0 B', 'nothing there'];
                continue;
            }

            $files = File::allFiles($from, true);
            $bytes = array_sum(array_map(fn ($f) => $f->getSize(), $files));
            $clashes = 0;

            if (! $dry) {
                foreach ($files as $f) {
                    $target = $to.'/'.$f->getRelativePathname();
                    if (file_exists($target)) {
                        $clashes++;
                        continue; // never overwrite; reported below
                    }
                    File::ensureDirectoryExists(dirname($target));
                    File::move($f->getPathname(), $target);
                    $moved++;
                }
                $this->removeEmptyDirs($from);
            }

            $rows[] = [$prefix, count($files), $this->size($bytes), $dry ? 'would move' : ($clashes ? "{$clashes} kept (already at target)" : 'moved')];
        }

        $this->table(['Folder', 'Files', 'Size', 'Result'], $rows);
        $this->info($dry ? 'Dry run: nothing moved.' : "{$moved} files moved ".($back ? 'back to public/.' : 'to '.Media::root().'.'));

        return self::SUCCESS;
    }

    private function removeEmptyDirs(string $dir): void
    {
        foreach (glob($dir.'/*', GLOB_ONLYDIR) ?: [] as $sub) {
            $this->removeEmptyDirs($sub);
        }
        if (is_dir($dir) && count(scandir($dir)) === 2) {
            @rmdir($dir);
        }
    }

    private function size(int $bytes): string
    {
        foreach (['B', 'KB', 'MB', 'GB'] as $unit) {
            if ($bytes < 1024) {
                return round($bytes, 1).' '.$unit;
            }
            $bytes /= 1024;
        }

        return round($bytes, 1).' TB';
    }
}
