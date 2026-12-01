<?php

namespace App\Http\Controllers;

use App\Models\newVersion;
use App\Models\newFeedbackSet;
use App\Models\newFeedback;
use App\Models\newBanner;
use App\Models\newVideo;
use App\Models\newGif;
use App\Models\newSocial;
use Illuminate\Http\Request;
use App\Models\BannerSize;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use App\Support\SafeName;
use App\Support\SafeZip;
use App\Http\Concerns\AuthorizesPreviewAccess;
use ZipArchive;

class NewBannerController extends Controller
{
    use AuthorizesPreviewAccess;

    /**
     * Display a listing of the resource.
     */
    public function index() {}

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(newBanner $newBanner)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(newBanner $newBanner)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, newBanner $newBanner, $id)
    {
        // The previous version of this method had no validate() call,
        // so any extension/MIME could be uploaded and renamed to .zip.
        // Locking it down to actual ZIPs (and capping size) keeps the
        // extractor from being handed arbitrary attacker bytes.
        $request->validate([
            'size_id' => 'nullable|integer|exists:banner_sizes,id',
            'file'    => 'nullable|file|mimes:zip|max:51200', // 50 MB
        ]);

        DB::beginTransaction();
        try {
            $banner = $newBanner->findOrFail($id);
            $this->authorizeBanner($banner);

            // Update name, size, position if provided
            $banner->update([
                // `input($k, $default)` only falls back when the key is absent;
                // ConvertEmptyStringsToNull turns a blank field into a present
                // null, which would hit the NOT NULL column. `??` covers both.
                'size_id' => $request->input('size_id') ?? $banner->size_id,
                // Add other fields if needed
            ]);

            // If a new file is uploaded, replace the file and update path/size
            if ($request->hasFile('file')) {
                // Delete previous banner folder
                if ($banner->path) {
                    $oldPath = \App\Support\Media::path($banner->path);
                    if (is_dir($oldPath)) {
                        File::deleteDirectory($oldPath);
                    }
                }

                $previewName = SafeName::segment($banner->version->feedbackset->feedback->category->preview->name ?? null, 'banner');
                $uniqueSuffix = uniqid('_');
                $uploadDir = \App\Support\Media::path("uploads/banners");
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }
                $zipName = $previewName . $uniqueSuffix . '.zip';
                $zipPath = $uploadDir . '/' . $zipName;
                $request->file('file')->move($uploadDir, $zipName);

                // Calculate zip size
                $zipSizeBytes = filesize($zipPath);
                $zipSize = $zipSizeBytes < 1048576
                    ? round($zipSizeBytes / 1024, 2) . ' KB'
                    : round($zipSizeBytes / 1048576, 2) . ' MB';

                // Extract zip — SafeZip walks the entry table and
                // refuses any name containing `..`, an absolute path,
                // or a Windows drive prefix (ZIP-slip protection).
                $extractDir = $uploadDir . '/' . $previewName . $uniqueSuffix;
                try {
                    SafeZip::extract($zipPath, $extractDir);
                } finally {
                    if (is_file($zipPath)) {
                        @unlink($zipPath);
                    }
                }

                $banner->update([
                    'name' => $zipName,
                    'path' => "uploads/banners/{$previewName}{$uniqueSuffix}/",
                    'file_size' => $zipSize,
                ]);
            }

            DB::commit();
            return response('', 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response($e->getMessage(), 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(newBanner $newBanner, $id)
    {
        DB::beginTransaction();
        try {
            $banner = $newBanner->findOrFail($id);
            $this->authorizeBanner($banner);

            // Delete the folder from the path
            if ($banner->path) {
                $bannerPath = \App\Support\Media::path($banner->path);
                if (is_dir($bannerPath)) {
                    File::deleteDirectory($bannerPath);
                }
            }

            // Delete the row
            $banner->delete();

            DB::commit();
            return response('', 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response($e->getMessage(), 500);
        }
    }

    function download($id)
    {
        $banner = newBanner::findOrFail($id);
        $this->authorizeBanner($banner);
        $folderPath = \App\Support\Media::path($banner->path);

        // Ensure trailing slash
        if (substr($folderPath, -1) !== DIRECTORY_SEPARATOR) {
            $folderPath .= DIRECTORY_SEPARATOR;
        }

        if (!is_dir($folderPath)) {
            abort(404, 'Banner folder not found.');
        }

        // Create a temporary zip file
        $zipFileName = 'banner_' . basename($folderPath) . '.zip';
        \Illuminate\Support\Facades\File::ensureDirectoryExists(storage_path('app/tmp'));
        $zipFilePath = storage_path('app/tmp/'.$zipFileName);

        $zip = new \ZipArchive;
        if ($zip->open($zipFilePath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($folderPath),
                \RecursiveIteratorIterator::LEAVES_ONLY
            );

            foreach ($files as $name => $file) {
                if (!$file->isDir()) {
                    $filePath = $file->getRealPath();
                    $relativePath = substr($filePath, strlen($folderPath));
                    $zip->addFile($filePath, $relativePath);
                }
            }
            $zip->close();
        } else {
            abort(500, 'Could not create ZIP file.');
        }

        // Return the zip as a download and delete after send
        return response()->download($zipFilePath)->deleteFileAfterSend(true);
    }
}
