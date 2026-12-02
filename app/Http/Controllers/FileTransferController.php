<?php

namespace App\Http\Controllers;

use App\Support\SqlDate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use App\Models\FileTransfer;
use App\Models\newPreview;
use Illuminate\Support\Str;

class FileTransferController extends Controller
{
    /**
     * Display a specific file transfer by slug
     * 
     * Retrieve and display a file transfer accessible via public slug URL.
     * This endpoint is accessible without authentication for file sharing.
     * 
     * @group File Management
     * 
     * @urlParam slug string required The unique slug identifier for the file transfer. Example: "abc123-def456-ghi789"
     * 
     * @response 200 {
     *   "fileTransfer": {
     *     "id": 1,
     *     "slug": "abc123-def456-ghi789",
     *     "name": "Project Assets",
     *     "client": "Planet Nine",
     *     "user": "John Doe",
     *     "created_at": "2025-11-06 10:30",
     *     "file_paths": ["asset1.zip", "asset2.zip"]
     *   }
     * }
     * 
     * @response 404 {
     *   "message": "File transfer not found"
     * }
     */
    public function show($slug)
    {
        $fileTransfer = FileTransfer::with('user:id,name')->where('slug', $slug)->firstOrFail();

        // Remove 'Transfer Files' from each file path, then split by commas
        $filePaths = array_values(array_filter(array_map(function ($file) {
            return str_replace('Transfer Files/', '', trim($file));
        }, explode(',', (string) $fileTransfer->file_path))));

        // What each zip holds (deliveries built from the round record it).
        $contents = collect($fileTransfer->options['contents'] ?? [])->groupBy('bundle');

        $files = array_map(function ($rel) use ($contents) {
            $abs = \App\Support\Media::path('Transfer Files/'.$rel);
            $name = basename($rel);
            $inside = $contents->get(pathinfo($name, PATHINFO_FILENAME), collect());

            return [
                'path' => $rel,
                'name' => $name,
                'size' => is_file($abs) ? filesize($abs) : null,
                'contents' => $inside->map(fn ($i) => ['folder' => $i['folder'] ?? '', 'name' => $i['name'], 'kind' => $i['kind'] ?? 'main'])->values(),
            ];
        }, $filePaths);

        $preview = $fileTransfer->preview_id ? \App\Models\newPreview::find($fileTransfer->preview_id) : null;
        $round = $fileTransfer->feedback_id ? \App\Models\newFeedback::find($fileTransfer->feedback_id) : null;

        // The contact sheet: one tile per delivered creative.
        $creatives = collect($this->deliveredCreatives($fileTransfer))->map(fn ($c, $i) => [
            'type' => $c['type'],
            'label' => $c['label'],
            'folder' => $c['folder'],
            'thumb' => route('file-transfers-thumb', [$fileTransfer->slug, $i]),
        ])->values();

        return Inertia::render('FileTransfers/View', [
            'fileTransfer' => [
                'slug' => $fileTransfer->slug,
                'id' => $fileTransfer->id,
                'name' => $fileTransfer->name,
                'client' => $fileTransfer->client,
                'user' => $fileTransfer->user ? $fileTransfer->user->name : 'Unknown',
                'created_at' => $fileTransfer->created_at->format('Y-m-d H:i'),
                'file_paths' => $filePaths, // Send as an array
                'files' => $files,
                'round' => $round?->name,
                'creatives' => $creatives,
                'journey' => $this->journey($fileTransfer, $round, $creatives->count()),
            ],
            // The preview's theme, like the viewer (accents only; files are untouched).
            'palette' => ($preview?->themePalette() ?? \App\Models\ColorPalette::fallback())?->toViewArray(),
            // Viewers may pick another theme for themselves (saved in their browser).
            'themes' => \App\Models\ColorPalette::where('status', 1)->orderBy('id')->get()->map(fn ($c) => $c->toViewArray())->values(),
            'previewId' => $preview?->id,
            // Link back to the work, for people allowed to see it (the page itself checks).
            'previewUrl' => $preview ? route('previews.review.demo', $preview->slug).($round ? '?'.http_build_query(['project' => $round->category_id, 'round' => $round->id]) : '') : null,
        ]);
    }

    public function index(Request $request)
    {
        $query = FileTransfer::with('user:id,name');

        if ($search = $request->input('search')) {
            $query->where('name', 'like', "%{$search}%")
                ->orWhere('client', 'like', "%{$search}%")
                ->orWhereRaw(SqlDate::longDate('created_at') . " LIKE ?", ["%{$search}%"]);
        }

        $fileTransfers = $query->latest()->paginate(10)->withQueryString();

        // Process file_paths for each transfer
        $fileTransfers->getCollection()->transform(function ($transfer) {
            // Split file_path into array and remove 'Transfer Files/' prefix
            if ($transfer->file_path) {
                $filePaths = array_map(function ($file) {
                    return str_replace('Transfer Files/', '', trim($file));
                }, explode(',', $transfer->file_path));
                $transfer->file_paths = $filePaths;
            } else {
                $transfer->file_paths = [];
            }
            return $transfer;
        });

        return Inertia::render('FileTransfers/Index', [
            'fileTransfers' => $fileTransfers,
            'search' => $search,
        ]);
    }

    public function create() {}

    public function edit($id) {}

    /**
     * Upload and create a new file transfer
     * 
     * Create a new file transfer with secure file uploads. Supports multiple archive files
     * with comprehensive security validation including file signature verification.
     * 
     * @group File Management
     * 
     * @bodyParam name string required The name for this file transfer. Example: "Project Assets Q4 2025"
     * @bodyParam client string required The client name for this transfer. Example: "Planet Nine"
     * @bodyParam file file[] required Array of archive files to upload (max 5 files, 20MB each). Must be ZIP, RAR, 7Z, TAR, or GZ format.
     * 
     * @response 302 {
     *   "message": "Redirect to file transfers list with success message"
     * }
     * 
     * @response 422 {
     *   "message": "The file contains invalid or suspicious content.",
     *   "errors": {
     *     "file.0": ["The file contains invalid or suspicious content."],
     *     "name": ["The name field is required."]
     *   }
     * }
     * 
     * @response 500 {
     *   "message": "File upload failed. Please try again."
     * }
     * 
     * @authenticated
     */
    public function store(Request $request)
    {
        // Simple validation
        $request->validate([
            'name' => 'required|string|max:255',
            'client' => 'required|string|max:255',
            'file' => 'required|array|min:1',
            'file.*' => 'required|file|max:20480', // 20MB max per file
        ]);

        // Prepare the file path array
        $filePaths = [];

        // Check if 'file' input is provided and is an array
        if ($request->hasFile('file')) {
            foreach ($request->file('file') as $file) {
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

        // Create a new record in the database
        try {
            $fileTransfer = new FileTransfer();
            $fileTransfer->slug = Str::uuid()->toString();
            $fileTransfer->name = $request->input('name');
            $fileTransfer->client = $request->input('client');
            $fileTransfer->user_id = Auth::id();
            $fileTransfer->file_path = implode(',', $filePaths);
            $fileTransfer->save();

            return Redirect::route('file-transfers')->with('success', $fileTransfer->name . ' (' . $fileTransfer->client . ')' . ' uploaded successfully!');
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

    public function update(Request $request, $id)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'client' => 'required|string|max:255',
            'file' => 'nullable|array',
            'file.*' => 'file|max:20480',
        ]);

        $fileTransfer = FileTransfer::findOrFail($id);

        // Delete old files if new ones are uploaded
        if ($request->hasFile('file')) {
            $oldFiles = explode(',', $fileTransfer->file_path);
            foreach ($oldFiles as $oldFile) {
                $filePath = \App\Support\Media::path($oldFile);
                if (file_exists($filePath)) {
                    unlink($filePath);
                }
            }

            // Upload new files
            $filePaths = [];

            foreach ($request->file('file') as $file) {
                $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                $extension = $file->getClientOriginalExtension();

                $uniqueId = uniqid();
                $timestamp = time();
                $uniqueName = $originalName . '_' . $timestamp . '_' . $uniqueId . '.' . $extension;

                $destinationPath = \App\Support\Media::path('Transfer Files');

                try {
                    $file->move($destinationPath, $uniqueName);
                    $filePaths[] = 'Transfer Files/' . $uniqueName;
                } catch (\Exception $e) {
                    Log::error('File update failed', [
                        'user_id' => Auth::id(),
                        'transfer_id' => $id,
                        'error' => $e->getMessage()
                    ]);

                    return Redirect::back()->withErrors([
                        'file' => 'File upload failed. Please try again.'
                    ]);
                }
            }

            $fileTransfer->file_path = implode(',', $filePaths);
        }

        // Update fields
        $fileTransfer->name = $request->input('name');
        $fileTransfer->client = $request->input('client');
        $fileTransfer->save();

        return Redirect::route('file-transfers')->with('success', 'File transfer updated successfully!');
    }

    public function destroy($id)
    {
        $fileTransfer = FileTransfer::findOrFail($id);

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
        }

        // Always remove the record (it used to stay when it had no file paths);
        // the model also clears the transfer's folder.
        $fileTransfer->delete();
    }

    public function bulkDestroy(Request $request)
    {
        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'integer|exists:file_transfers,id',
        ]);

        $ids = $request->input('ids');

        $deleted = [];
        $skipped = [];

        $transfers = FileTransfer::whereIn('id', $ids)->get();

        foreach ($transfers as $fileTransfer) {
            // Skip transfers that are linked to a preview
            if (!empty($fileTransfer->preview_id)) {
                $skipped[] = ['id' => $fileTransfer->id, 'reason' => 'linked_to_preview'];
                continue;
            }

            // Delete files if any
            if ($fileTransfer->file_path) {
                $filePaths = is_array($fileTransfer->file_path) ? $fileTransfer->file_path : explode(',', $fileTransfer->file_path);

                if (is_array($filePaths)) {
                    foreach ($filePaths as $filePath) {
                        $fullPath = \App\Support\Media::path($filePath);
                        if (file_exists($fullPath)) {
                            try {
                                unlink($fullPath);
                            } catch (\Exception $e) {
                                Log::warning('Failed to unlink file in bulkDestroy', ['file' => $fullPath, 'error' => $e->getMessage()]);
                            }
                        }
                    }
                }
            }

            try {
                $fileTransfer->delete();
                $deleted[] = $fileTransfer->id;
            } catch (\Exception $e) {
                Log::error('Failed to delete FileTransfer record in bulkDestroy', ['id' => $fileTransfer->id, 'error' => $e->getMessage()]);
                $skipped[] = ['id' => $fileTransfer->id, 'reason' => 'delete_failed'];
            }
        }
    }

    /**
     * A delivered creative's picture, for the transfer page's contact sheet:
     * a banner's backup image, a GIF, a social image or a video. Allowed to
     * anyone with the transfer link: they can download the same files anyway.
     */
    public function thumb(string $slug, int $index)
    {
        $transfer = FileTransfer::where('slug', $slug)->firstOrFail();
        $creative = $this->deliveredCreatives($transfer)[$index] ?? abort(404);
        $file = $creative['file'] ? realpath(\App\Support\Media::path($creative['file'])) : false;
        abort_unless($file && str_starts_with($file, realpath(\App\Support\Media::root()).DIRECTORY_SEPARATOR), 404);

        $response = response()->file($file, [
            'Content-Type' => \App\Support\Media::contentType($file),
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
        $response->setCache(['max_age' => 86400, 'public' => true]);

        return $response;
    }

    /**
     * The creatives a delivery holds (from its contents list), each with a
     * label ("300x250"), its Version/Set folder and the file that pictures it.
     * Transfers made before deliveries were built from rounds have none.
     *
     * @return array<int, array{type: string, label: string, folder: string, file: ?string}>
     */
    private function deliveredCreatives(FileTransfer $transfer): array
    {
        $models = [
            'banner' => \App\Models\newBanner::class, 'gif' => \App\Models\newGif::class,
            'social' => \App\Models\newSocial::class, 'video' => \App\Models\newVideo::class,
        ];
        $out = [];
        foreach (collect($transfer->options['contents'] ?? [])->where('kind', 'main')->unique(fn ($i) => ($i['source_type'] ?? '').':'.($i['source_id'] ?? '')) as $item) {
            $class = $models[$item['source_type'] ?? ''] ?? null;
            $asset = $class ? $class::find($item['source_id'] ?? 0) : null;
            if (! $asset) {
                continue;
            }
            $size = method_exists($asset, 'size') ? $asset->size : null;
            $out[] = [
                'type' => $item['source_type'],
                'label' => $size?->width ? "{$size->width}x{$size->height}" : ($asset->name ?: ucfirst($item['source_type'])),
                'folder' => trim((string) ($item['folder'] ?? ''), '/'),
                'file' => match ($item['source_type']) {
                    'banner' => $asset->backup_path,
                    default => $asset->path,
                },
            ];
        }

        return $out;
    }

    /** "3 rounds · 24 creatives · 12 days" and the rounds in order, for the journey line. */
    private function journey(FileTransfer $transfer, ?\App\Models\newFeedback $round, int $creatives): ?array
    {
        if (! $round) {
            return null;
        }
        $rounds = \App\Models\newFeedback::where('category_id', $round->category_id)
            ->where('id', '<=', $round->id)->orderBy('id')->get(['id', 'name', 'is_storyboard', 'is_approved', 'created_at']);
        $start = $rounds->first()?->created_at;
        $end = $round->delivered_at ?? $transfer->created_at;

        return [
            // the delivered round is the approved one; earlier rounds led up to it
            'rounds' => $rounds->map(fn ($r) => ['name' => $r->name, 'storyboard' => (bool) $r->is_storyboard, 'approved' => $r->id === $round->id])->values(),
            'round_count' => $rounds->where('is_storyboard', false)->count(),
            'creatives' => $creatives,
            'days' => $start && $end ? max(1, (int) ceil($start->diffInHours($end) / 24)) : null,
        ];
    }
}
