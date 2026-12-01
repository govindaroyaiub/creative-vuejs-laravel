<?php

namespace App\Http\Controllers;

use App\Models\newPreview;
use App\Http\Concerns\AuthorizesPreviewAccess;
use Illuminate\Http\Request;
use ZipArchive;
use Inertia\Inertia;
use getID3;
use App\Models\Client;
use App\Models\User;
use App\Models\BannerSize;
use App\Models\newCategory;
use App\Models\newFeedback;
use App\Models\newFeedbackSet;
use App\Models\newVersion;
use App\Models\newBanner;
use App\Models\ColorPalette;
use App\Models\VideoSize;
use App\Models\FileTransfer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;

class NewFeedbackController extends Controller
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
    public function show(newFeedback $newFeedback)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit($id) {}

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, newFeedback $newFeedback, $id) {}

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(newFeedback $newFeedback, $id)
    {
        DB::beginTransaction();
        try {
            // Get the feedback to delete
            $feedback = $newFeedback->findOrFail($id);
            $this->authorizeFeedback($feedback);
            // Lazy loading is disabled outside production, so load the whole subtree up front.
            $feedback->load(['feedbackSets.versions.banners', 'feedbackSets.versions.videos', 'feedbackSets.versions.socials', 'feedbackSets.versions.gifs']);

            // Get the category type for folder deletion
            $category = $feedback->category;
            $folderMap = [
                'banner' => 'uploads/banners',
                'video' => 'uploads/videos',
                'gif' => 'uploads/gifs',
                'social' => 'uploads/socials',
            ];
            $folder = $folderMap[$category->type] ?? null;

            // Delete all related sets, versions, banners, and files
            foreach ($feedback->feedbackSets as $set) {
                foreach ($set->versions as $version) {
                    if ($category->type === 'banner') {
                        foreach ($version->banners as $banner) {
                            // Delete banner folder/file based on category type
                            if ($folder && $banner->path) {
                                $bannerPath = \App\Support\Media::path($banner->path);
                                if (is_dir($bannerPath)) {
                                    \Illuminate\Support\Facades\File::deleteDirectory($bannerPath);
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
                    if ($category->type === 'gif') {
                        foreach ($version->gifs as $gif) {
                            // Delete gif image file
                            if ($folder && $gif->path) {
                                $gifPath = \App\Support\Media::path($gif->path);
                                if (file_exists($gifPath)) {
                                    @unlink($gifPath);
                                }
                            }
                            $gif->delete();
                        }
                    }
                    $version->delete();
                }
                $set->delete();
            }

            // Store if this feedback was active
            $wasActive = $feedback->is_active == 1;
            $categoryId = $feedback->category_id;

            // A delivered round takes its transfers with it (files included, via
            // FileTransfer::booted), and the project falls back to its previous
            // delivery, if any.
            if ($feedback->is_delivered) {
                $lifecycle = app(\App\Services\RoundLifecycle::class);
                foreach ($lifecycle->transfersOf($feedback) as $transfer) {
                    $transfer->delete();
                }
            }

            // Delete the feedback itself
            $feedback->delete();

            if ($category->file_transfer_id && ! FileTransfer::whereKey($category->file_transfer_id)->exists()) {
                $latest = FileTransfer::whereIn('feedback_id', newFeedback::where('category_id', $categoryId)->where('is_delivered', true)->pluck('id'))
                    ->orderByDesc('id')->value('id');
                newCategory::whereKey($categoryId)->update(['file_transfer_id' => $latest]);
            }

            // If deleted feedback was active, set last feedback as active (if any)
            if ($wasActive) {
                $lastFeedback = newFeedback::where('category_id', $categoryId)
                    ->orderByDesc('id')
                    ->first();
                if ($lastFeedback) {
                    $lastFeedback->is_active = 1;
                    $lastFeedback->save();
                }
            }

            DB::commit();
            return response('', 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response($e->getMessage(), 500);
        }
    }

    public function approve(newFeedback $newFeedback, $id, Request $request)
    {
        try {
            // Get the feedback to approve
            $feedback = $newFeedback->findOrFail($id);
            $this->authorizeFeedback($feedback);
            $previewId = $feedback->category->preview->id;
            $category = $feedback->category;

            // Legacy upload flow (old Update page): it delivers, so it counts deliveries.
            $totalApprovedFeedbacks = newFeedback::where('category_id', $category->id)
                ->where('is_delivered', true)
                ->count();

            if ($totalApprovedFeedbacks != 0) {
                return response('Only one approved feedback is allowed per category.', 400);
            } else {
                $filePaths = [];
                if ($request->hasFile('files')) {
                    foreach ($request->file('files') as $file) {
                        $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                        $extension = $file->getClientOriginalExtension();
                        $fileSize = $file->getSize(); // Get size before moving

                        // Generate a unique name
                        $uniqueId = uniqid();
                        $timestamp = time();
                        $newFileName = $originalName . '_' . $timestamp . '_' . $uniqueId . '.' . $extension;

                        $destinationPath = \App\Support\Media::path('Transfer Files');

                        // Ensure directory exists
                        if (!file_exists($destinationPath)) {
                            mkdir($destinationPath, 0755, true);
                        }

                        try {
                            $file->move($destinationPath, $newFileName);
                            $filePaths[] = 'Transfer Files/' . $newFileName;
                        } catch (\Exception $e) {
                            Log::error('File upload failed', [
                                'user_id' => Auth::id(),
                                'filename' => $newFileName,
                                'error' => $e->getMessage()
                            ]);

                            return Redirect::back()->withErrors([
                                'file' => 'File upload failed. Please try again.'
                            ]);
                        }
                    }
                }
                try {
                    $fileTransfer = new FileTransfer();
                    $fileTransfer->slug = Str::uuid()->toString();
                    $fileTransfer->name = $request->input('transfer_name');
                    $fileTransfer->client = $request->input('client_name');
                    $fileTransfer->preview_id = $previewId;
                    $fileTransfer->user_id = Auth::id();
                    $fileTransfer->file_path = implode(',', $filePaths);
                    $fileTransfer->save();

                    newCategory::where('id', $feedback->category_id)->update(['file_transfer_id' => $fileTransfer->id]);

                    $fileTransfer->feedback_id = $feedback->id;
                    $fileTransfer->save();
                    $feedback->is_delivered = true;
                    $feedback->delivered_at = now();
                    $feedback->save();

                    // Notify users about feedback approval
                    \App\Services\NotificationService::notifyFeedbackApproved($feedback, Auth::id());

                    return response('', 200);
                } catch (\Exception $e) {
                    // Clean up uploaded files if database save fails
                    foreach ($filePaths as $filePath) {
                        $fullPath = \App\Support\Media::path($filePath);
                        if (file_exists($fullPath)) {
                            unlink($fullPath);
                        }
                    }

                    Log::error('File transfer creation failed', [
                        'user_id' => Auth::id(),
                        'error' => $e->getMessage()
                    ]);

                    return Redirect::back()->withErrors([
                        'file' => 'Failed to create file transfer record.'
                    ]);
                }
            }
        } catch (\Exception $e) {
            return response($e->getMessage(), 500);
        }
    }

    /** Legacy route: withdraws the round's delivery (see RoundLifecycle). */
    public function disapprove(newFeedback $newFeedback, $id)
    {
        $feedback = $newFeedback->findOrFail($id);
        $this->authorizeFeedback($feedback);

        try {
            app(\App\Services\RoundLifecycle::class)->withdrawDelivery($feedback, (int) Auth::id(), request('note') ?: 'Delivery withdrawn.');
        } catch (\DomainException $e) {
            return response($e->getMessage(), 422);
        }

        \App\Services\NotificationService::notifyFeedbackDisapproved($feedback, Auth::id());

        return response('', 200);
    }
}
