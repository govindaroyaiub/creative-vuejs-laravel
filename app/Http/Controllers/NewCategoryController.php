<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use ZipArchive;
use Inertia\Inertia;
use getID3;
use App\Models\newCategory;
use App\Models\newFeedback;
use App\Models\newFeedbackSet;
use App\Models\newVersion;
use App\Models\newPreview;
use App\Models\newBanner;
use App\Http\Concerns\AuthorizesPreviewAccess;
use App\Models\BannerSize;
use App\Models\VideoSize;
use App\Models\FileTransfer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\File;

class NewCategoryController extends Controller
{
    use AuthorizesPreviewAccess;

    /**
     * Display a listing of the resource.
     */
    public function index(newPreview $preview) {}


    /**
     * Show the form for creating a new resource.
     */
    public function create($id) {}

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, $id) {}

    /**
     * Display the specified resource.
     */
    public function show(newCategory $newCategory)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(newCategory $newCategory, $id) {}

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, newCategory $newCategory, $id) {}

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(newCategory $newCategory, $id)
    {
        DB::beginTransaction();
        try {
            // Get the category to delete
            $category = $newCategory->findOrFail($id);
            $this->authorizeCategory($category);
            // Lazy loading is disabled outside production, so load the whole subtree up front.
            $category->load(['feedbacks.feedbackSets.versions.banners', 'feedbacks.feedbackSets.versions.videos', 'feedbacks.feedbackSets.versions.socials', 'feedbacks.feedbackSets.versions.gifs']);

            $fileTransfer = FileTransfer::find($category->file_transfer_id);
            if ($fileTransfer) {
                // Check if file_path is not null or empty
                if ($fileTransfer->file_path) {
                    // Assuming 'file_path' is a string (no need for json_decode)
                    $filePaths = is_array($fileTransfer->file_path) ? $fileTransfer->file_path : explode(',', $fileTransfer->file_path);

                    // Make sure filePaths is an array before looping through it
                    if (is_array($filePaths)) {
                        // Loop through each file and delete
                        foreach ($filePaths as $filePath) {
                            // Full path on the media disk (App\Support\Media)
                            $fullPath = \App\Support\Media::path($filePath);

                            // Check if the file exists and delete it
                            if (file_exists($fullPath)) {
                                unlink($fullPath); // Delete the file
                            }
                        }
                    }
                    // After deleting the files, delete the database record
                    $fileTransfer->delete();
                }
            }

            // Delete all related feedbacks, sets, versions, banners, and files
            // Delete category folder based on type
            $folderMap = [
                'banner' => 'uploads/banners',
                'video' => 'uploads/videos',
                'gif' => 'uploads/gifs',
                'social' => 'uploads/socials',
            ];
            $folder = $folderMap[$category->type] ?? null;
            if ($folder) {
                // If you store category folders by name or id, adjust this path
                $categoryFolder = $folder . '/' . $category->id;
                $fullPath = \App\Support\Media::path($categoryFolder);
                if (is_dir($fullPath)) {
                    File::deleteDirectory($fullPath);
                }
            }

            foreach ($category->feedbacks as $feedback) {
                foreach ($feedback->feedbackSets as $set) {
                    foreach ($set->versions as $version) {
                        if ($category->type === 'banner') {
                            foreach ($version->banners as $banner) {
                                // Delete banner folder/file
                                if ($banner->path) {
                                    $bannerPath = \App\Support\Media::path($banner->path);
                                    if (is_dir($bannerPath)) {
                                        File::deleteDirectory($bannerPath);
                                    }
                                }
                                $banner->delete();
                            }
                        }
                        if ($category->type === 'video') {
                            foreach ($version->videos as $video) {
                                // Delete video file
                                if ($folder && $video->path) {
                                    $videoPath = \App\Support\Media::path($video->path);
                                    if (file_exists($videoPath)) {
                                        @unlink($videoPath);
                                    }
                                }
                                // Delete companion banner file
                                if ($folder && $video->companion_banner_path) {
                                    $bannerPath = \App\Support\Media::path($video->companion_banner_path);
                                    if (file_exists($bannerPath)) {
                                        @unlink($bannerPath);
                                    }
                                }
                                $video->delete();
                            }
                        }
                        if ($category->type === 'gif') {
                            foreach ($version->gifs as $gif) {
                                // Delete gif image file
                                if ($gif->path) {
                                    $gifPath = \App\Support\Media::path($gif->path);
                                    if (file_exists($gifPath)) {
                                        @unlink($gifPath);
                                    }
                                }
                                $gif->delete();
                            }
                        }
                        if ($category->type === 'social') {
                            foreach ($version->socials as $social) {
                                // Delete social image file
                                if ($folder && $social->path) {
                                    $socialPath = \App\Support\Media::path($social->path);
                                    if (file_exists($socialPath)) {
                                        @unlink($socialPath);
                                    }
                                }
                                $social->delete();
                            }
                        }
                        $version->delete();
                    }
                    $set->delete();
                }
                $feedback->delete();
            }

            // Store if this category was active
            $wasActive = $category->is_active == 1;

            // Delete the category itself
            $category->delete();

            // If deleted category was active, set last category as active
            if ($wasActive) {
                $lastCategory = newCategory::where('preview_id', $category->preview_id)
                    ->orderByDesc('id')
                    ->first();
                if ($lastCategory) {
                    $lastCategory->is_active = 1;
                    $lastCategory->save();
                }
            }

            DB::commit();
            return redirect()->route('previews.update.all', $category->preview_id)->with('success', 'Category and all related data deleted successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }
}
