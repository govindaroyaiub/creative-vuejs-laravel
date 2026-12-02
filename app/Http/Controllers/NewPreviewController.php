<?php

namespace App\Http\Controllers;

use App\Support\SqlDate;
use App\Models\newPreview;
use Illuminate\Http\Request;
use ZipArchive;
use App\Support\SafeName;
use App\Support\SafeZip;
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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use App\Models\newVideo;
use App\Models\newGif;
use App\Models\newSocial;
use App\Models\FileTransfer;
use App\Models\TourGuide;
use Carbon\Carbon;
use Illuminate\Validation\Rule;
use App\Http\Concerns\AuthorizesPreviewAccess;

class NewPreviewController extends Controller
{
    use AuthorizesPreviewAccess;

    /**
     * Display a listing of previews
     * 
     * Get a paginated list of all previews with search functionality.
     * 
     * @group Preview Management
     * 
     * @queryParam search string Filter previews by name, client, uploader, or date. Example: "Project Alpha"
     * @queryParam page integer Page number for pagination. Example: 1
     * 
     * @response 200 {
     *   "data": [
     *     {
     *       "id": 1,
     *       "name": "Project Alpha Campaign",
     *       "slug": "project-alpha-campaign-abc123",
     *       "client": {
     *         "id": 1,
     *         "name": "Planet Nine"
     *       },
     *       "uploader": {
     *         "id": 1,
     *         "name": "John Doe"
     *       },
     *       "created_at": "2025-11-06T10:30:00Z",
     *       "categories_count": 3,
     *       "total_feedbacks": 12
     *     }
     *   ],
     *   "links": { ... },
     *   "meta": { ... }
     * }
     * 
     * @authenticated
     */
    public function index(Request $request)
    {
        $clientIdOfLoggedInUser = Auth::user()->client_id;
        $client = Client::find($clientIdOfLoggedInUser);

        // Grid view needs more data for grouping with See More/Less, table needs traditional pagination
        $view = $request->input('view', 'grid');
        $perPage = $view === 'grid' ? 100 : 10;

        // `users.client_id` is nullable and deleting a client nulls it, so the
        // client can legitimately be missing — array access on null 500'd here.
        // Matches AuthorizesPreviewAccess::isPlanetNineStaff().
        if ($client?->name === 'Planet Nine') {
            $query = newPreview::with(['client', 'uploader', 'colorPalette', 'categories.feedbacks']);

            if ($search = $request->input('search')) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhereHas('client', fn($q2) => $q2->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('uploader', fn($q3) => $q3->where('name', 'like', "%{$search}%"))
                        ->orWhereRaw(SqlDate::longDate('created_at') . " LIKE ?", ["%{$search}%"]);
                });
            }

            // Apply date range filters
            if ($fromDate = $request->input('from_date')) {
                $query->whereDate('created_at', '>=', $fromDate);
            }
            if ($toDate = $request->input('to_date')) {
                $query->whereDate('created_at', '<=', $toDate);
            }

            // Apply uploader filter
            if ($uploaderId = $request->input('uploader_id')) {
                $query->where('uploader_id', $uploaderId);
            }

            // Apply keywords filter
            if ($keywords = $request->input('keywords')) {
                $query->where(function ($q) use ($keywords) {
                    $q->where('name', 'like', "%{$keywords}%")
                        ->orWhereHas('client', fn($q2) => $q2->where('name', 'like', "%{$keywords}%"));
                });
            }

            $previews = $query->orderBy('created_at', 'desc')->paginate($perPage)->withQueryString();

            // Batch the team-member lookup: one query for the whole page instead of one per preview.
            $usersById = User::whereIn('id',
                collect($previews->items())->flatMap(fn($p) => $p->team_members ?? [])->unique()
            )->get(['id', 'name'])->keyBy('id');

            $previews->through(fn($preview) => tap($preview, fn($preview) =>
                $preview->team_users = collect($preview->team_members ?? [])
                    ->map(fn($id) => $usersById->get($id))
                    ->filter()->values()
            ));

            return Inertia::render('Previews/Index', [
                'previews' => $previews,
                'search' => $search,
                'clients' => Client::orderBy('name')->get(['id', 'name', 'preview_url']),
                'users' => User::orderBy('name')->get(['id', 'name']),
                'colorPalettes' => ColorPalette::orderBy('name')->get(['id', 'name']),
                'bannerSizes' => BannerSize::orderBy('width')->orderBy('height')->get(['id', 'width', 'height'])->map(fn($s) => tap($s, fn($s) => $s->name = "{$s->width}x{$s->height}")),
                'videoSizes' => VideoSize::orderBy('name')->orderBy('width')->orderBy('height')->get(['id', 'name', 'width', 'height'])->map(fn($s) => tap($s, fn($s) => $s->name = "{$s->name}")),
                'auth' => ['user' => Auth::user()],
            ]);
        } else {
            $query = newPreview::with(['client', 'uploader', 'colorPalette', 'categories.feedbacks'])
                ->where('client_id', $clientIdOfLoggedInUser);

            if ($search = $request->input('search')) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhereHas('client', fn($q2) => $q2->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('uploader', fn($q3) => $q3->where('name', 'like', "%{$search}%"))
                        ->orWhereRaw(SqlDate::longDate('created_at') . " LIKE ?", ["%{$search}%"]);
                });
            }

            // Apply date range filters
            if ($fromDate = $request->input('from_date')) {
                $query->whereDate('created_at', '>=', $fromDate);
            }
            if ($toDate = $request->input('to_date')) {
                $query->whereDate('created_at', '<=', $toDate);
            }

            // Apply uploader filter
            if ($uploaderId = $request->input('uploader_id')) {
                $query->where('uploader_id', $uploaderId);
            }

            // Apply keywords filter
            if ($keywords = $request->input('keywords')) {
                $query->where(function ($q) use ($keywords) {
                    $q->where('name', 'like', "%{$keywords}%")
                        ->orWhereHas('client', fn($q2) => $q2->where('name', 'like', "%{$keywords}%"));
                });
            }

            $previews = $query->orderBy('created_at', 'desc')->paginate($perPage)->withQueryString();

            // Batch the team-member lookup: one query for the whole page instead of one per preview.
            $usersById = User::whereIn('id',
                collect($previews->items())->flatMap(fn($p) => $p->team_members ?? [])->unique()
            )->get(['id', 'name'])->keyBy('id');

            $previews->through(fn($preview) => tap($preview, fn($preview) =>
                $preview->team_users = collect($preview->team_members ?? [])
                    ->map(fn($id) => $usersById->get($id))
                    ->filter()->values()
            ));

            return Inertia::render('Previews/GuestIndex', [
                'previews' => $previews,
                'search' => $search ?? null,
                'clients' => Client::where('id', $clientIdOfLoggedInUser)->orderBy('name')->get(['id', 'name', 'preview_url']),
                'users' => User::where('client_id', $clientIdOfLoggedInUser)->orderBy('name')->get(['id', 'name']),
                'colorPalettes' => ColorPalette::orderBy('name')->get(['id', 'name']),
                'bannerSizes' => BannerSize::orderBy('width')->orderBy('height')->get(['id', 'width', 'height'])->map(fn($s) => tap($s, fn($s) => $s->name = "{$s->width}x{$s->height}")),
                'videoSizes' => VideoSize::orderBy('name')->orderBy('width')->orderBy('height')->get(['id', 'name', 'width', 'height'])->map(fn($s) => tap($s, fn($s) => $s->name = "{$s->name}")),
                'auth' => ['user' => Auth::user()],
            ]);
        }
    }



    /**
     * Show the form for creating a new resource.
     */
    public function create() {}

    /**
     * Create a new preview project
     * 
     * Store a newly created preview with all its configuration settings.
     * 
     * @group Preview Management
     * 
     * @bodyParam name string required The name of the preview project. Example: "Summer Campaign 2025"
     * @bodyParam client_id integer required The ID of the client. Example: 1
     * @bodyParam header_logo_id integer required The ID of the header logo client. Example: 1
     * @bodyParam color_palette_id integer required The ID of the color palette to use. Example: 3
     * @bodyParam requires_login boolean Whether the preview requires login to view. Example: true
     * @bodyParam show_planetnine_logo boolean Whether to show Planet Nine logo. Example: false
     * @bodyParam show_sidebar_logo boolean Whether to show sidebar logo. Example: true
     * @bodyParam show_footer boolean Whether to show footer. Example: true
     * @bodyParam team_ids array required Array of team member user IDs. Example: [1, 2, 3]
     * 
     * @response 302 {
     *   "message": "Redirect to preview update page"
     * }
     * 
     * @response 422 {
     *   "message": "The given data was invalid.",
     *   "errors": {
     *     "name": ["The name field is required."],
     *     "client_id": ["The selected client id is invalid."]
     *   }
     * }
     * 
     * @authenticated
     */
    public function store(Request $request)
    {
        $validates = $request->validate([
            'name' => 'required|string|max:255',
            'client_id' => 'required|exists:clients,id',
            'header_logo_id' => 'required|exists:clients,id',
            'color_palette_id' => 'required|exists:color_palettes,id',
            'requires_login' => 'boolean',
            'show_planetnine_logo' => 'boolean',
            'show_sidebar_logo' => 'boolean',
            'show_footer' => 'boolean',
            'team_ids' => 'required|array',
            'team_ids.*' => 'exists:users,id',
        ]);

        $preview = null;

        DB::transaction(function () use ($request, &$preview) {
            $preview = newPreview::create([
                'slug' => Str::uuid()->toString(),
                'name' => $request->name,
                'client_id' => $request->client_id,
                'header_logo_id' => $request->header_logo_id,
                // These columns are NOT NULL with a default. The toggles are
                // optional in the validator, so reading them raw wrote null and
                // the insert failed — `boolean()` folds a missing or "false"
                // value to false. `show_footer` was validated but never saved.
                'requires_login' => $request->boolean('requires_login'),
                'show_planetnine_logo' => $request->boolean('show_planetnine_logo', true),
                'show_sidebar_logo' => $request->boolean('show_sidebar_logo', true),
                'show_footer' => $request->boolean('show_footer', true),
                'team_members' => $request->team_ids,
                'color_palette_id' => $request->color_palette_id,
                'uploader_id' => Auth::id(),
            ]);
        });

        // Redirect to bulkEdit with the new preview's ID
        return redirect()->route('previews.update.all', $preview->id)
            ->with('success', 'Preview created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show($slug)
    {
        $preview = newPreview::with(['client.colorPalette', 'colorPalette', 'uploader'])->where('slug', $slug)->firstOrFail();
        $fileTransfer = FileTransfer::find($preview->filetransfer_id);
        $id = $preview_id = $preview->id;

        // ✅ Check if login is required
        if ($preview->requires_login && !Auth::check()) {
            // Store redirect path in session
            Session::put('preview_redirect_after_login', route('previews-show', $slug));
            return Inertia::render('Previews/Login', [
                'preview_id' => $id,
            ]);
        }
        // Logged in, but not someone this login-required preview is for.
        abort_unless($preview->canBeViewedBy(Auth::user()), 403, "You don't have access to this preview.");

        // Continue with preview rendering
        // Old viewer: palette images are gone, so its image slots are empty and
        // the colour slots come from the theme's two accents.
        $color_palettes = (object) array_merge([
            'feedbackTab_active_image' => null, 'feedbackTab_inactive_image' => null,
            'rightSideTab_feedback_description_image' => null, 'rightSideTab_color_palette_image' => null,
            'header_image' => null, 'name' => null, 'primary' => null, 'secondary' => null,
        ], $this->viewerPalette($preview)?->toViewArray() ?? []);
        $client = Client::select(['id', 'name', 'logo'])->find($preview->client_id);
        $header_logo = Client::select(['id', 'name', 'logo'])->find($preview->header_logo_id);
        $all_colors = ColorPalette::where('status', 1)->select('id', 'name', 'primary', 'secondary')->get()->map(function ($color) {
            return [
                'id' => $color->id,
                'hex' => $color->primary,
                'name' => $color->name,
                'border' => $color->secondary ?: $color->primary,
            ];
        });

        $color_name = $color_palettes->name;
        $primary = $color_palettes->primary;
        $secondary = $color_palettes->secondary;
        $tertiary = $color_palettes->tertiary;
        $quaternary = $color_palettes->quaternary;
        $quinary = $color_palettes->quinary;
        $senary = $color_palettes->senary;
        $septenary = $color_palettes->septenary;
        $feedback_active_image = $color_palettes->feedbackTab_active_image;
        $feedback_inactive_image = $color_palettes->feedbackTab_inactive_image;
        $rightTab_feedback_description_image = $color_palettes->rightSideTab_feedback_description_image;
        $rightTab_color_palette_image = $color_palettes->rightSideTab_color_palette_image;
        $header_image = $color_palettes->header_image;

        $authUserClientName = Auth::check()
            ? (Client::select(['id', 'name'])->find(Auth::user()->client_id)?->name ?? 'Unknown')
            : 'guest';

        // Get tour guide status from database
        $tourGuide = TourGuide::first();
        $showIntro = $tourGuide ? $tourGuide->is_active : true;

        return Inertia::render('Previews/Show', [
            'preview' => $preview,
            'client' => $client,
            'primary' => $primary,
            'secondary' => $secondary,
            'tertiary' => $tertiary,
            'quaternary' => $quaternary,
            'quinary' => $quinary,
            'senary' => $senary,
            'septenary' => $septenary,
            'headerImage' => $header_image,
            'headerLogo' => $header_logo,
            'allColors' => $all_colors,
            'rightTabColorPaletteImage' => $rightTab_color_palette_image,
            'rightTabFeedbackDescriptionImage' => $rightTab_feedback_description_image,
            'feedbackActiveImage' => $feedback_active_image,
            'feedbackInactiveImage' => $feedback_inactive_image,
            'authUserClientName' => $authUserClientName,
            'previewId' => $preview_id,
            'isAuthenticated' => Auth::check(),
            'intro' => $showIntro,
        ]);
    }

    public function show2($slug)
    {
        $preview = newPreview::with(['client.colorPalette', 'colorPalette', 'uploader'])->where('slug', $slug)->firstOrFail();

        if ($preview->requires_login && !Auth::check()) {
            Session::put('preview_redirect_after_login', route('previews-show-2', $slug));
            return Inertia::render('Previews/Login', [
                'preview_id' => $preview->id,
            ]);
        }
        // Logged in, but not someone this login-required preview is for.
        abort_unless($preview->canBeViewedBy(Auth::user()), 403, "You don't have access to this preview.");

        $palette = $preview->themePalette();
        $client = Client::select(['id', 'name', 'logo'])->find($preview->client_id);
        $headerLogo = Client::select(['id', 'name', 'logo'])->find($preview->header_logo_id);

        $allColors = ColorPalette::where('status', 1)->orderBy('id')->get()->map(fn ($c) => $c->toViewArray());

        $authUserClientName = Auth::check()
            ? (Client::select(['id', 'name'])->find(Auth::user()->client_id)?->name ?? 'Unknown')
            : 'guest';

        return Inertia::render('Previews/Show2', [
            'preview'            => $preview,
            'client'             => $client,
            'headerLogo'         => $headerLogo,
            'palette'            => $palette?->toViewArray(),
            'allColors'          => $allColors,
            'authUserClientName' => $authUserClientName,
            'previewId'          => $preview->id,
            'isAuthenticated'    => Auth::check(),
            // First paint gets the whole active round, so the page renders the
            // real cards at their real sizes with no loading request at all.
            // Who is looking: a user, a verified guest, or null (asked on first comment / approval).
            'viewer'             => app(\App\Http\Controllers\GuestController::class)->identity(request(), $preview),
            'initialPayload'     => app(newPreviewApiController::class)->previewPayload(
                (int) $preview->id,
                request()->integer('project') ?: null,
                request()->integer('round') ?: null,
            ),
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(newPreview $newPreview)
    {
        $this->authorizePreview($newPreview);
        $teamIds = $newPreview->team_members ?? []; // already an array if casted

        $teamUsers = User::whereIn('id', $teamIds)->get(['id', 'name']);

        return Inertia::render('Previews/Edit', [
            'preview' => $newPreview,
            // Pre-formatted for the datetime-local field so the value round-trips
            // in the app timezone without any browser-tz conversion drift.
            'createdAtLocal' => $newPreview->created_at?->format('Y-m-d\TH:i'),
            'clients' => Client::all(['id', 'name']),
            'headerLogos' => Client::all(['id', 'name']),
            'users' => User::all(['id', 'name']),
            'palettes' => ColorPalette::all(['id', 'name']),
            'teamUsers' => $teamUsers,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, newPreview $newPreview)
    {
        $this->authorizePreview($newPreview);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'client_id' => ['required', 'exists:clients,id'],
            'header_logo_id' => ['required', 'exists:clients,id'],
            'team_ids' => ['required', 'array'],
            'team_ids.*' => ['exists:users,id'],
            'color_palette_id' => ['nullable', 'exists:color_palettes,id'],
            'requires_login' => ['required', 'boolean'],
            'show_planetnine_logo' => ['required', 'boolean'],
            'show_sidebar_logo' => ['required', 'boolean'],
            'show_footer' => ['required', 'boolean'],
            'created_at' => ['nullable', 'date'],
        ]);

        $newPreview->update([
            'name' => $validated['name'],
            'client_id' => $validated['client_id'],
            'header_logo_id' => $validated['header_logo_id'],
            'team_members' => $validated['team_ids'], // will be stored as JSON
            'color_palette_id' => $validated['color_palette_id'],
            'requires_login' => $validated['requires_login'],
            'show_planetnine_logo' => $validated['show_planetnine_logo'],
            'show_sidebar_logo' => $validated['show_sidebar_logo'],
            'show_footer' => $validated['show_footer'],
        ]);

        // created_at is a guarded timestamp, so set it explicitly. Parsed in the
        // app timezone to match the Y-m-d\TH:i value sent by the edit form.
        if (! empty($validated['created_at'])) {
            $newPreview->created_at = Carbon::parse($validated['created_at']);
            $newPreview->save();
        }

        return redirect()
            ->route('previews-edit', $newPreview->id)
            ->with('success', 'Preview updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(newPreview $newPreview)
    {
        $this->authorizePreview($newPreview);
        DB::transaction(function () use ($newPreview) {
            // Eager-load the whole subtree once so the cascade below doesn't lazy-load
            // a query at every level (categories -> feedbacks -> ... -> assets).
            $preview = newPreview::with([
                'categories.feedbacks.feedbackSets.versions.banners',
                'categories.feedbacks.feedbackSets.versions.videos',
                'categories.feedbacks.feedbackSets.versions.socials',
                'categories.feedbacks.feedbackSets.versions.gifs',
            ])->findOrFail($newPreview->id);

            // Batch the file-transfer lookup across all categories (was one query per category).
            $transfers = FileTransfer::whereIn('id',
                $preview->categories->pluck('file_transfer_id')->filter()->unique()
            )->get()->keyBy('id');

            foreach ($preview->categories as $category) {
                foreach ($category->feedbacks as $feedback) {
                    foreach ($feedback->feedbackSets as $set) {
                        foreach ($set->versions as $version) {
                            foreach ($version->banners as $banner) {
                                $this->deletePath($banner->path);
                                $banner->delete();
                            }
                            foreach ($version->videos as $video) {
                                $this->deletePath($video->path);
                                if ($video->companion_banner_path) {
                                    $this->deletePath($video->companion_banner_path);
                                }
                                $video->delete();
                            }
                            foreach ($version->socials as $social) {
                                $this->deletePath($social->path);
                                $social->delete();
                            }
                            foreach ($version->gifs as $gif) {
                                $this->deletePath($gif->path);
                                $gif->delete();
                            }
                        }
                        $set->delete();
                    }
                    $feedback->delete();
                }
                $fileTransfer = $transfers->get($category->file_transfer_id);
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
                $category->delete();
            }
            $preview->delete();
        });

        return redirect()->route('previews-index')->with('success', 'Preview and all related files deleted successfully.');
    }

    protected function deletePath($relativePath)
    {
        $fullPath = \App\Support\Media::path($relativePath);

        if (File::exists($fullPath)) {
            if (File::isDirectory($fullPath)) {
                File::deleteDirectory($fullPath); // used for banner folders
            } elseif (File::isFile($fullPath)) {
                File::delete($fullPath); // used for single video/gif/social files
            }
        }
    }

    public function updatePreview($id)
    {
        $preview = newPreview::with([
            'categories.feedbacks.feedbackSets.versions.banners.size',
            'categories.feedbacks.feedbackSets.versions.videos.size',
            'categories.feedbacks.feedbackSets.versions.socials',
            'categories.feedbacks.feedbackSets.versions.gifs.size',
        ])->findOrFail($id);
        $this->authorizePreview($preview);

        $preview_id = $preview->id;
        // Attach file transfer slug to each category (if present) so frontend can link to transfers.
        // Batch the lookup: one query for all categories instead of one per category.
        $slugById = FileTransfer::whereIn('id',
            $preview->categories->pluck('file_transfer_id')->filter()->unique()
        )->pluck('slug', 'id');
        foreach ($preview->categories as $category) {
            $category->file_transfer_slug = $slugById->get($category->file_transfer_id);
            // App-tz formatted creation timestamp for the editable DateTimePicker.
            $category->created_at_local = $category->created_at?->format('Y-m-d\TH:i');
        }
        $preview_name = $preview->name;
        $client = Client::select(['id', 'name', 'logo'])->find($preview->client_id);
        $client_name = $client->name;

        return Inertia::render('Previews/Update2', [
            'preview' => $preview,
            'preview_id' => $preview_id,
            // per-category transfer slugs are attached on the preview.categories items
            'preview_name' => $preview_name,
            'preview_slug' => $preview->slug,
            'client_name' => $client_name,
            'bannerSizes' => BannerSize::orderBy('width')->orderBy('height')->get(),
            'videoSizes' => VideoSize::orderBy('width')->orderBy('height')->get(),
        ]);
    }

    public function updatePreview2($id)
    {
        $preview = newPreview::with([
            'categories.feedbacks.feedbackSets.versions.banners.size',
            'categories.feedbacks.feedbackSets.versions.videos.size',
            'categories.feedbacks.feedbackSets.versions.socials',
            'categories.feedbacks.feedbackSets.versions.gifs.size',
        ])->findOrFail($id);
        $this->authorizePreview($preview);

        // Batch the lookup: one query for all categories instead of one per category.
        $slugById = FileTransfer::whereIn('id',
            $preview->categories->pluck('file_transfer_id')->filter()->unique()
        )->pluck('slug', 'id');
        foreach ($preview->categories as $category) {
            $category->file_transfer_slug = $slugById->get($category->file_transfer_id);
            // App-tz formatted creation timestamp for the editable DateTimePicker.
            $category->created_at_local = $category->created_at?->format('Y-m-d\TH:i');
        }

        $client = Client::select(['id', 'name', 'logo'])->find($preview->client_id);

        return Inertia::render('Previews/Update2', [
            'preview'      => $preview,
            'preview_id'   => $preview->id,
            'preview_name' => $preview->name,
            'preview_slug' => $preview->slug,
            'client_name'  => $client?->name,
            'bannerSizes'  => BannerSize::orderBy('width')->orderBy('height')->get(),
            'videoSizes'   => VideoSize::orderBy('width')->orderBy('height')->get(),
        ]);
    }

    /**
     * The old viewer's theme picker reloads with ?theme=<id>. That pick is the
     * viewer's alone and is never saved; without it, the preview's own theme.
     */
    private function viewerPalette(newPreview $preview): ?ColorPalette
    {
        $pick = request()->integer('theme');

        return ($pick ? ColorPalette::where('status', 1)->find($pick) : null) ?? $preview->themePalette();
    }

    /**
     * Index the preview's loaded tree by id, and refuse the save unless every
     * id in the payload sits under the same parent it was sent under.
     *
     * The editor never moves rounds, versions or sets between parents, so a
     * mismatch is either a stale page or a tampered request; either way
     * nothing is written. A child with an id under a new (id-less) parent is
     * refused for the same reason.
     *
     * @return array{categories: array, feedbacks: array, sets: array, versions: array}
     */
    private function ownedTree(newPreview $preview, array $categories): array
    {
        $tree = ['categories' => [], 'feedbacks' => [], 'sets' => [], 'versions' => []];
        foreach ($preview->categories as $category) {
            $tree['categories'][$category->id] = $category;
            foreach ($category->feedbacks as $feedback) {
                $tree['feedbacks'][$feedback->id] = $feedback;
                foreach ($feedback->feedbackSets as $set) {
                    $tree['sets'][$set->id] = $set;
                    foreach ($set->versions as $version) {
                        $tree['versions'][$version->id] = $version;
                    }
                }
            }
        }

        // Does $id exist at this level, under $parentId (null = new parent)?
        $owned = function (string $level, $id, ?string $parentKey = null, $parentId = null) use ($tree): bool {
            $model = $tree[$level][(int) $id] ?? null;
            if (! $model) {
                return false;
            }

            return $parentKey === null || ($parentId !== null && (int) $model->{$parentKey} === (int) $parentId);
        };

        $ok = true;
        foreach ($categories as $cat) {
            $catId = $cat['id'] ?? null;
            if ($catId !== null && ! $owned('categories', $catId)) {
                $ok = false;
            }
            foreach ($cat['feedbacks'] ?? [] as $fb) {
                $fbId = $fb['id'] ?? null;
                if ($fbId !== null && ! $owned('feedbacks', $fbId, 'category_id', $catId)) {
                    $ok = false;
                }
                foreach ($fb['feedback_sets'] ?? [] as $set) {
                    $setId = $set['id'] ?? null;
                    if ($setId !== null && ! $owned('sets', $setId, 'feedback_id', $fbId)) {
                        $ok = false;
                    }
                    foreach ($set['versions'] ?? [] as $ver) {
                        $verId = $ver['id'] ?? null;
                        if ($verId !== null && ! $owned('versions', $verId, 'feedback_set_id', $setId)) {
                            $ok = false;
                        }
                    }
                }
            }
        }

        if (! $ok) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'categories' => 'Some items in this save no longer belong to this preview. Reload the page and try again.',
            ]);
        }

        return $tree;
    }

    public function bulkEdit(Request $request, $id)
    {
        $this->authorizePreviewById((int) $id);

        // Idempotency: if the client sent an `idempotency_key`, refuse to
        // process the same key twice. Cache::add returns false if the key
        // already exists, which means the original request already landed.
        $idempotencyKey = $request->input('idempotency_key');
        if ($idempotencyKey) {
            $cacheKey = "bulk-edit:{$id}:{$idempotencyKey}";
            $acquired = Cache::add($cacheKey, 1, now()->addMinutes(10));
            if (!$acquired) {
                // Already processed (or in flight). Send the user back to the
                // edit page; their state will reload from the DB.
                return back()->with('flash', ['message' => 'Save already applied.']);
            }
        }

        $validated = $request->validate([
            'preview_id' => 'required|exists:new_previews,id',
            'categories' => 'required|array|min:1',
            'categories.*.id' => 'nullable|integer',
            'categories.*.name' => 'required|string|max:255',
            'categories.*.type' => ['required', \Illuminate\Validation\Rule::in(['banner', 'video', 'social', 'gif'])],
            'categories.*.created_at' => 'nullable|date',
            'categories.*.feedbacks' => 'required|array|min:1',
            'categories.*.feedbacks.*.id' => 'nullable|integer',
            'categories.*.feedbacks.*.name' => 'required|string|max:255',
            'categories.*.feedbacks.*.description' => 'required|string|max:1000',
            'categories.*.feedbacks.*.feedback_sets' => 'required|array|min:1',
            'categories.*.feedbacks.*.feedback_sets.*.id' => 'nullable|integer',
            'categories.*.feedbacks.*.feedback_sets.*.name' => 'nullable|string|max:255',
            'categories.*.feedbacks.*.feedback_sets.*.versions' => 'required|array|min:1',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.id' => 'nullable|integer',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.name' => 'nullable|string|max:255',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.banners' => 'array',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.banners.*.id' => 'nullable|integer',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.banners.*.name' => 'nullable|string|max:255',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.banners.*.size_id' => 'required_if:categories.*.type,banner|exists:banner_sizes,id',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.banners.*.position' => 'required|integer',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.banners.*.file' => 'nullable|file|mimes:zip',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.socials' => 'array',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.socials.*.id' => 'nullable|integer',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.socials.*.name' => 'nullable|string|max:255',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.socials.*.position' => 'required|integer',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.socials.*.placement' => ['nullable', \Illuminate\Validation\Rule::in(newSocial::PLACEMENTS)],
            // SVG dropped on purpose: SVGs can carry inline <script>
            // tags and execute as JS when served from the same origin
            // as the app — that's a stored-XSS primitive.
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.socials.*.file' => 'nullable|file|mimes:jpeg,png,webp,bmp,jpg|max:51200',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.gifs' => 'array',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.gifs.*.id' => 'nullable|integer',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.gifs.*.name' => 'nullable|string|max:255',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.gifs.*.size_id' => 'required|exists:banner_sizes,id',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.gifs.*.position' => 'required|integer',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.gifs.*.file' => 'nullable|file|mimes:gif',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.videos' => 'array',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.videos.*.id' => 'nullable|integer',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.videos.*.codec' => 'nullable|string|max:255',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.videos.*.aspect_ratio' => 'nullable|string|max:255',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.videos.*.fps' => 'nullable|string|max:255',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.videos.*.placement' => ['nullable', \Illuminate\Validation\Rule::in(newVideo::PLACEMENTS)],
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.videos.*.size_id' => 'required_if:categories.*.type,video|exists:video_sizes,id',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.videos.*.position' => 'required|integer',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.videos.*.file' => 'nullable|file|mimes:mp4,mov,avi,wmv,mkv',
            'categories.*.feedbacks.*.feedback_sets.*.versions.*.videos.*.companion_banner' => 'nullable|file|mimes:jpeg,png,webp,bmp,gif,jpg|max:20480',
            // Add similar validation for socials, videos, gifs if needed
        ], [
            // Every level requires at least one child, and an empty array
            // appends nothing to FormData — so the key is simply missing and
            // the default message is the raw path, e.g.
            // "The categories.0.feedbacks.0.feedback_sets.0.versions field is
            // required." Nobody can act on that.
            //
            // The wording follows the editor's labels, which are deliberately
            // swapped relative to these column names: a `feedback_set` is shown
            // as a "version" and a `version` as a "set". See Inspector.vue.
            'categories.required' => 'A preview needs at least one project.',
            'categories.min' => 'A preview needs at least one project.',
            'categories.*.feedbacks.required' => 'Every project needs at least one revision round.',
            'categories.*.feedbacks.min' => 'Every project needs at least one revision round.',
            'categories.*.feedbacks.*.feedback_sets.required' => 'Every revision round needs at least one version.',
            'categories.*.feedbacks.*.feedback_sets.min' => 'Every revision round needs at least one version.',
            'categories.*.feedbacks.*.feedback_sets.*.versions.required' => 'Every version needs at least one set.',
            'categories.*.feedbacks.*.feedback_sets.*.versions.min' => 'Every version needs at least one set.',
        ]);

        $preview = newPreview::with([
            'categories.feedbacks.feedbackSets.versions.banners',
            'categories.feedbacks.feedbackSets.versions.socials',
            'categories.feedbacks.feedbackSets.versions.videos',
            'categories.feedbacks.feedbackSets.versions.gifs',
        ])->findOrFail($id);

        // Every id in the payload must sit under its own parent in THIS
        // preview. Without this, an id from another preview would be renamed,
        // and the assets it has that are missing from the payload deleted.
        $tree = $this->ownedTree($preview, $validated['categories']);

        // Check if this is the first bulk edit (preview has no categories yet)
        // If so, enable notification batching to consolidate all notifications into one
        $isFirstBulkEdit = $preview->categories->isEmpty();

        if ($isFirstBulkEdit) {
            \App\Services\NotificationService::beginBatch($preview->id, Auth::id());
        }

        // Group every activity-log entry written during this bulkEdit under a
        // single batch_uuid so the History sidebar can collapse them as one
        // "save event" instead of N individual rows.
        \Spatie\Activitylog\Facades\LogBatch::startBatch();

        DB::transaction(function () use ($validated, $preview, $tree) {
            $submittedCategoryIds = [];
            $submittedFeedbackIds = [];
            $submittedSetIds = [];
            $submittedVersionIds = [];
            $submittedBannerIds = [];

            foreach ($validated['categories'] as $catData) {
                // Category
                if (isset($catData['id'])) {
                    $category = $tree['categories'][$catData['id']];
                    // Attach the parent in memory before saving. The
                    // activity-log hook reads `preview_name` during the
                    // `updated` event, and it now only walks relations that
                    // are already loaded (see ResolvesPreviewName) — without
                    // this the log name would lose the preview.
                    $category->setRelation('preview', $preview);
                    $category->update([
                        'name' => $catData['name'],
                        'type' => $catData['type'],
                        // Do NOT update is_active here!
                    ]);
                    // created_at is a guarded timestamp — set it explicitly
                    // when the editor sent an override (app-tz parsed).
                    if (! empty($catData['created_at'])) {
                        $category->created_at = Carbon::parse($catData['created_at']);
                        $category->save();
                    }
                    $submittedCategoryIds[] = $category->id;
                    // Do NOT update other categories' is_active here!
                } else {
                    $category = newCategory::create([
                        'preview_id' => $preview->id,
                        'name' => $catData['name'],
                        'type' => $catData['type'],
                        'is_active' => true,
                    ]);
                    if (! empty($catData['created_at'])) {
                        $category->created_at = Carbon::parse($catData['created_at']);
                        $category->save();
                    }
                    $submittedCategoryIds[] = $category->id;
                    // Set all other categories to inactive
                    newCategory::where('preview_id', $preview->id)
                        ->where('id', '!=', $category->id)
                        ->update(['is_active' => false]);
                }

                // Feedbacks
                foreach ($catData['feedbacks'] as $fbData) {
                    if (isset($fbData['id'])) {
                        $feedback = $tree['feedbacks'][$fbData['id']];
                        // Parent in memory so the activity-log name keeps the preview.
                        $feedback->setRelation('category', $category);
                        $feedback->update([
                            'name' => $fbData['name'],
                            'description' => $fbData['description'],
                            // Do NOT update is_active here!
                        ]);
                        $submittedFeedbackIds[] = $feedback->id;
                        // Do NOT update other feedbacks' is_active here!
                    } else {
                        $feedback = newFeedback::create([
                            'category_id' => $category->id,
                            'name' => $fbData['name'],
                            'description' => $fbData['description'],
                            'is_active' => true,
                        ]);
                        $submittedFeedbackIds[] = $feedback->id;
                        // Set all other feedbacks to inactive
                        newFeedback::where('category_id', $category->id)
                            ->where('id', '!=', $feedback->id)
                            ->update(['is_active' => false]);
                    }

                    // Feedback Sets
                    foreach ($fbData['feedback_sets'] as $setData) {
                        if (isset($setData['id'])) {
                            $set = $tree['sets'][$setData['id']];
                            // Parent in memory so the activity-log name keeps the preview.
                            $set->setRelation('feedback', $feedback);
                            $set->update([
                                'name' => $setData['name'] ?? '',
                            ]);
                            $submittedSetIds[] = $set->id;
                        } else {
                            $set = newFeedbackSet::create([
                                'feedback_id' => $feedback->id,
                                'name' => $setData['name'] ?? '',
                            ]);
                            $submittedSetIds[] = $set->id;
                        }

                        // Versions
                        foreach ($setData['versions'] as $verData) {
                            if (isset($verData['id'])) {
                                $version = $tree['versions'][$verData['id']];
                                // Parent in memory so the activity-log name keeps the preview.
                                $version->setRelation('feedbackset', $set);
                                $version->update([
                                    'name' => $verData['name'] ?? '',
                                ]);
                                $submittedVersionIds[] = $version->id;
                            } else {
                                $version = newVersion::create([
                                    'feedback_set_id' => $set->id,
                                    'name' => $verData['name'] ?? '',
                                ]);
                                $submittedVersionIds[] = $version->id;
                                $version = newVersion::with('banners', 'socials', 'videos', 'gifs')->find($version->id);
                            }

                            if (!$version) continue;

                            // BANNERS
                            if ($catData['type'] === 'banner') {
                                $existingBanners = $version->banners ? $version->banners->keyBy('id') : collect();
                                $currentBannerIds = [];
                                if (isset($verData['banners'])) {
                                    foreach ($verData['banners'] as $bannerData) {
                                        if (isset($bannerData['id']) && $existingBanners->has($bannerData['id'])) {
                                            $banner = $existingBanners[$bannerData['id']];
                                            // Parent in memory: the activity-log hook reads preview_name
                                            // during `updated`, and rearranging makes `position` dirty.
                                            $banner->setRelation('version', $version);
                                            $banner->update([
                                                'name' => $bannerData['name'] ?? $banner->name,
                                                'size_id' => $bannerData['size_id'],
                                                'position' => $bannerData['position'],
                                            ]);
                                            $submittedBannerIds[] = $banner->id;
                                            $currentBannerIds[] = $banner->id;
                                            if (isset($bannerData['file']) && $bannerData['file'] instanceof \Illuminate\Http\UploadedFile) {
                                                $this->deletePath($banner->path);
                                                $previewName = SafeName::segment($preview->name, 'banner');
                                                $uniqueSuffix = uniqid('_');
                                                $uploadDir = \App\Support\Media::path("uploads/banners");
                                                if (!is_dir($uploadDir)) {
                                                    mkdir($uploadDir, 0777, true);
                                                }
                                                $zipName = $previewName . $uniqueSuffix . '.zip';
                                                $zipPath = $uploadDir . '/' . $zipName;
                                                $bannerData['file']->move($uploadDir, $zipName);

                                                $zipSizeBytes = filesize($zipPath);
                                                $zipSize = $zipSizeBytes < 1048576
                                                    ? round($zipSizeBytes / 1024, 2) . ' KB'
                                                    : round($zipSizeBytes / 1048576, 2) . ' MB';

                                                $extractDir = $uploadDir . '/' . $previewName . $uniqueSuffix;
                                                try {
                                                    SafeZip::extract($zipPath, $extractDir);
                                                } finally {
                                                    if (is_file($zipPath)) {
                                                        @unlink($zipPath);
                                                    }
                                                }

                                                $banner->update([
                                                    'path' => "uploads/banners/{$previewName}{$uniqueSuffix}/",
                                                    'file_size' => $zipSize,
                                                ]);
                                            }
                                        } else {
                                            if (isset($bannerData['file']) && $bannerData['file'] instanceof \Illuminate\Http\UploadedFile) {
                                                $previewName = SafeName::segment($preview->name, 'banner');
                                                $uniqueSuffix = uniqid('_');
                                                $uploadDir = \App\Support\Media::path("uploads/banners");
                                                if (!is_dir($uploadDir)) {
                                                    mkdir($uploadDir, 0777, true);
                                                }
                                                $zipName = $previewName . $uniqueSuffix . '.zip';
                                                $zipPath = $uploadDir . '/' . $zipName;
                                                $bannerData['file']->move($uploadDir, $zipName);

                                                $zipSizeBytes = filesize($zipPath);
                                                $zipSize = $zipSizeBytes < 1048576
                                                    ? round($zipSizeBytes / 1024, 2) . ' KB'
                                                    : round($zipSizeBytes / 1048576, 2) . ' MB';

                                                $extractDir = $uploadDir . '/' . $previewName . $uniqueSuffix;
                                                try {
                                                    SafeZip::extract($zipPath, $extractDir);
                                                } finally {
                                                    if (is_file($zipPath)) {
                                                        @unlink($zipPath);
                                                    }
                                                }

                                                $banner = newBanner::create([
                                                    'version_id' => $version->id,
                                                    'name' => $bannerData['name'] ?? ($previewName . $uniqueSuffix),
                                                    'size_id' => $bannerData['size_id'],
                                                    'position' => $bannerData['position'],
                                                    'path' => "uploads/banners/{$previewName}{$uniqueSuffix}/",
                                                    'file_size' => $zipSize,
                                                ]);
                                                $submittedBannerIds[] = $banner->id;
                                                $currentBannerIds[] = $banner->id;
                                            }
                                        }
                                    }
                                }
                                foreach ($existingBanners as $bannerId => $banner) {
                                    if (!in_array($bannerId, $currentBannerIds)) {
                                        $this->deletePath($banner->path);
                                        $banner->delete();
                                    }
                                }
                            }

                            // SOCIALS
                            if ($catData['type'] === 'social') {
                                $existingSocials = $version->socials ? $version->socials->keyBy('id') : collect();
                                $currentSocialIds = [];
                                if (isset($verData['socials'])) {
                                    foreach ($verData['socials'] as $socialData) {
                                        if (isset($socialData['id']) && $existingSocials->has($socialData['id'])) {
                                            $social = $existingSocials[$socialData['id']];
                                            // Parent in memory: the activity-log hook reads preview_name
                                            // during `updated`, and rearranging makes `position` dirty.
                                            $social->setRelation('version', $version);
                                            $social->update([
                                                'name' => $socialData['name'] ?? $social->name,
                                                // Sent as '' for "auto"; a payload without the key keeps the stored value.
                                                'placement' => array_key_exists('placement', $socialData) ? ($socialData['placement'] ?: null) : $social->placement,
                                                'position' => $socialData['position'],
                                            ]);
                                            $currentSocialIds[] = $social->id;
                                            if (isset($socialData['file']) && $socialData['file'] instanceof \Illuminate\Http\UploadedFile) {
                                                $this->deletePath($social->path);
                                                $uploadDir = \App\Support\Media::path("uploads/socials");
                                                if (!is_dir($uploadDir)) {
                                                    mkdir($uploadDir, 0777, true);
                                                }
                                                $filename = uniqid('social_') . '.' . $socialData['file']->getClientOriginalExtension();
                                                $socialData['file']->move($uploadDir, $filename);
                                                $social->update([
                                                    'path' => "uploads/socials/{$filename}",
                                                ]);
                                            }
                                        } else {
                                            if (isset($socialData['file']) && $socialData['file'] instanceof \Illuminate\Http\UploadedFile) {
                                                if ($socialData['file']->getMimeType() !== 'image/gif') {
                                                    $uploadDir = \App\Support\Media::path("uploads/socials");
                                                    if (!is_dir($uploadDir)) {
                                                        mkdir($uploadDir, 0777, true);
                                                    }
                                                    $filename = uniqid('social_') . '.' . $socialData['file']->getClientOriginalExtension();
                                                    $socialData['file']->move($uploadDir, $filename);

                                                    $social = newSocial::create([
                                                        'version_id' => $version->id,
                                                        'name' => $socialData['name'] ?? $filename,
                                                        'placement' => ($socialData['placement'] ?? null) ?: null,
                                                        'position' => $socialData['position'],
                                                        'path' => "uploads/socials/{$filename}",
                                                    ]);
                                                    $currentSocialIds[] = $social->id;
                                                }
                                            }
                                        }
                                    }
                                }
                                foreach ($existingSocials as $socialId => $social) {
                                    if (!in_array($socialId, $currentSocialIds)) {
                                        $this->deletePath($social->path);
                                        $social->delete();
                                    }
                                }
                            }

                            // VIDEOS
                            if ($catData['type'] === 'video') {
                                if ($catData['type'] === 'video') {
                                    $existingVideos = $version->videos ? $version->videos->keyBy('id') : collect();
                                    $currentVideoIds = [];
                                    if (isset($verData['videos'])) {
                                        foreach ($verData['videos'] as $videoData) {
                                            // Prepare file names
                                            $previewName = SafeName::segment($preview->name, 'video');
                                            $uniqueSuffix = uniqid('_');
                                            $videoFilename = $previewName . $uniqueSuffix . '.mp4';
                                            $bannerFilename = $previewName . $uniqueSuffix . '_banner';
                                            // Use extension from uploaded file if available
                                            if (isset($videoData['companion_banner']) && $videoData['companion_banner'] instanceof \Illuminate\Http\UploadedFile) {
                                                $bannerFilename .= '.' . $videoData['companion_banner']->getClientOriginalExtension();
                                            } else {
                                                $bannerFilename .= '.png';
                                            }

                                            if (isset($videoData['id']) && $existingVideos->has($videoData['id'])) {
                                                $video = $existingVideos[$videoData['id']];
                                                // Parent in memory: the activity-log hook reads preview_name
                                                // during `updated`, and rearranging makes `position` dirty.
                                                $video->setRelation('version', $version);
                                                $video->update([
                                                    'name' => $videoData['name'] ?? $video->name,
                                                    'codec' => $videoData['codec'] ?? $video->codec,
                                                    'aspect_ratio' => $videoData['aspect_ratio'] ?? $video->aspect_ratio,
                                                    'fps' => $videoData['fps'] ?? $video->fps,
                                                    'size_id' => $videoData['size_id'],
                                                    // Sent as '' for "auto"; a payload without the key keeps the stored value.
                                                    'placement' => array_key_exists('placement', $videoData) ? ($videoData['placement'] ?: null) : $video->placement,
                                                    'position' => $videoData['position'],
                                                ]);
                                                $currentVideoIds[] = $video->id;

                                                // Handle video file update
                                                if (isset($videoData['file']) && $videoData['file'] instanceof \Illuminate\Http\UploadedFile) {
                                                    $this->deletePath($video->path);
                                                    $uploadDir = \App\Support\Media::path("uploads/videos");
                                                    if (!is_dir($uploadDir)) {
                                                        mkdir($uploadDir, 0777, true);
                                                    }
                                                    $videoData['file']->move($uploadDir, $videoFilename);

                                                    // Calculate file size
                                                    $filePath = $uploadDir . '/' . $videoFilename;
                                                    $fileSizeBytes = filesize($filePath);
                                                    $fileSize = $fileSizeBytes < 1048576
                                                        ? round($fileSizeBytes / 1024, 2) . ' KB'
                                                        : round($fileSizeBytes / 1048576, 2) . ' MB';

                                                    $video->update([
                                                        'path' => "uploads/videos/{$videoFilename}",
                                                        'file_size' => $fileSize,
                                                    ]);
                                                }

                                                // Handle companion banner update
                                                if (isset($videoData['companion_banner']) && $videoData['companion_banner'] instanceof \Illuminate\Http\UploadedFile) {
                                                    if ($video->companion_banner_path) {
                                                        $this->deletePath($video->companion_banner_path);
                                                    }
                                                    $uploadDir = \App\Support\Media::path("uploads/videos");
                                                    if (!is_dir($uploadDir)) {
                                                        mkdir($uploadDir, 0777, true);
                                                    }
                                                    $videoData['companion_banner']->move($uploadDir, $bannerFilename);
                                                    $video->update([
                                                        'companion_banner_path' => "uploads/videos/{$bannerFilename}",
                                                    ]);
                                                }
                                            } else {
                                                // New video row
                                                $videoPath = null;
                                                $bannerPath = null;
                                                $fileSize = null;

                                                // Handle video file upload
                                                if (isset($videoData['file']) && $videoData['file'] instanceof \Illuminate\Http\UploadedFile) {
                                                    $uploadDir = \App\Support\Media::path("uploads/videos");
                                                    if (!is_dir($uploadDir)) {
                                                        mkdir($uploadDir, 0777, true);
                                                    }
                                                    $videoData['file']->move($uploadDir, $videoFilename);

                                                    $videoPath = "uploads/videos/{$videoFilename}";
                                                    $filePath = $uploadDir . '/' . $videoFilename;
                                                    $fileSizeBytes = filesize($filePath);
                                                    $fileSize = $fileSizeBytes < 1048576
                                                        ? round($fileSizeBytes / 1024, 2) . ' KB'
                                                        : round($fileSizeBytes / 1048576, 2) . ' MB';
                                                }

                                                // Handle companion banner upload
                                                if (isset($videoData['companion_banner']) && $videoData['companion_banner'] instanceof \Illuminate\Http\UploadedFile) {
                                                    $uploadDir = \App\Support\Media::path("uploads/videos");
                                                    if (!is_dir($uploadDir)) {
                                                        mkdir($uploadDir, 0777, true);
                                                    }
                                                    $videoData['companion_banner']->move($uploadDir, $bannerFilename);
                                                    $bannerPath = "uploads/videos/{$bannerFilename}";
                                                }

                                                $video = newVideo::create([
                                                    'name' => $videoData['name'] ?? $videoFilename,
                                                    'version_id' => $version->id,
                                                    'codec' => $videoData['codec'] ?? 'H264',
                                                    'aspect_ratio' => $videoData['aspect_ratio'] ?? '',
                                                    'fps' => $videoData['fps'] ?? '30 FPS',
                                                    'size_id' => $videoData['size_id'],
                                                    'placement' => ($videoData['placement'] ?? null) ?: null,
                                                    'position' => $videoData['position'],
                                                    'path' => $videoPath,
                                                    'file_size' => $fileSize,
                                                    'companion_banner_path' => $bannerPath,
                                                ]);
                                                $currentVideoIds[] = $video->id;
                                            }
                                        }
                                    }
                                    // Delete removed videos
                                    foreach ($existingVideos as $videoId => $video) {
                                        if (!in_array($videoId, $currentVideoIds)) {
                                            $this->deletePath($video->path);
                                            if ($video->companion_banner_path) {
                                                $this->deletePath($video->companion_banner_path);
                                            }
                                            $video->delete();
                                        }
                                    }
                                }
                            }

                            // GIFS (placeholder)
                            if ($catData['type'] === 'gif') {
                                $existingGifs = $version->gifs ? $version->gifs->keyBy('id') : collect();
                                $currentGifIds = [];
                                if (isset($verData['gifs'])) {
                                    foreach ($verData['gifs'] as $gifData) {
                                        if (isset($gifData['id']) && $existingGifs->has($gifData['id'])) {
                                            $gif = $existingGifs[$gifData['id']];
                                            // Parent in memory: the activity-log hook reads preview_name
                                            // during `updated`, and rearranging makes `position` dirty.
                                            $gif->setRelation('version', $version);
                                            $gif->update([
                                                'size_id' => $gifData['size_id'],
                                                'position' => $gifData['position'],
                                            ]);
                                            $currentGifIds[] = $gif->id;
                                            if (isset($gifData['file']) && $gifData['file'] instanceof \Illuminate\Http\UploadedFile) {
                                                // Delete old GIF
                                                $this->deletePath($gif->path);

                                                // Save new GIF
                                                $uploadDir = \App\Support\Media::path("uploads/gifs");
                                                if (!is_dir($uploadDir)) {
                                                    mkdir($uploadDir, 0777, true);
                                                }
                                                $filename = uniqid('gif_') . '.gif';
                                                $gifData['file']->move($uploadDir, $filename);

                                                // Calculate file size
                                                $filePath = $uploadDir . '/' . $filename;
                                                $fileSizeBytes = filesize($filePath);
                                                $fileSize = $fileSizeBytes < 1048576
                                                    ? round($fileSizeBytes / 1024, 2) . ' KB'
                                                    : round($fileSizeBytes / 1048576, 2) . ' MB';

                                                $gif->update([
                                                    'path' => "uploads/gifs/{$filename}",
                                                    'file_size' => $fileSize,
                                                ]);
                                            }
                                        } else {
                                            if (isset($gifData['file']) && $gifData['file'] instanceof \Illuminate\Http\UploadedFile) {
                                                $uploadDir = \App\Support\Media::path("uploads/gifs");
                                                if (!is_dir($uploadDir)) {
                                                    mkdir($uploadDir, 0777, true);
                                                }
                                                $filename = uniqid('gif_') . '.gif';
                                                $gifData['file']->move($uploadDir, $filename);

                                                // Calculate file size
                                                $filePath = $uploadDir . '/' . $filename;
                                                $fileSizeBytes = filesize($filePath);
                                                $fileSize = $fileSizeBytes < 1048576
                                                    ? round($fileSizeBytes / 1024, 2) . ' KB'
                                                    : round($fileSizeBytes / 1048576, 2) . ' MB';

                                                $gif = newGif::create([
                                                    'name' => $gifData['name'] ?? $filename,
                                                    'version_id' => $version->id,
                                                    'size_id' => $gifData['size_id'],
                                                    'position' => $gifData['position'],
                                                    'path' => "uploads/gifs/{$filename}",
                                                    'file_size' => $fileSize,
                                                ]);
                                                $currentGifIds[] = $gif->id;
                                            }
                                        }
                                    }
                                }
                                // Delete removed GIFs
                                foreach ($existingGifs as $gifId => $gif) {
                                    if (!in_array($gifId, $currentGifIds)) {
                                        $this->deletePath($gif->path);
                                        $gif->delete();
                                    }
                                }
                            }
                        }
                    }
                }
            }
        });

        // If we were batching notifications, send the consolidated notification now
        if ($isFirstBulkEdit) {
            \App\Services\NotificationService::endBatch();
        }

        \Spatie\Activitylog\Facades\LogBatch::endBatch();

        return redirect()->route('previews.update.all', $preview->id)
            ->with('success', 'Bulk update successful.');
    }

    /**
     * Activity log for one preview, scoped to the preview itself plus all of
     * its current children (categories → feedbacks → sets → versions →
     * banners/videos/socials/gifs). Each row already includes Spatie's
     * `batch_uuid`, which the front-end uses to group rows that came from a
     * single Save All into one collapsible event.
     *
     * Note: hard-deleted children fall out of this scope because we walk the
     * live tree to gather IDs. That's acceptable for now — the common case
     * (created / updated children that still exist) is fully covered.
     */
    public function activityLog(Request $request, $id)
    {
        $preview = newPreview::with([
            'categories:id,preview_id',
            'categories.feedbacks:id,category_id',
            'categories.feedbacks.feedbackSets:id,feedback_id',
            'categories.feedbacks.feedbackSets.versions:id,feedback_set_id',
            'categories.feedbacks.feedbackSets.versions.banners:id,version_id',
            'categories.feedbacks.feedbackSets.versions.videos:id,version_id',
            'categories.feedbacks.feedbackSets.versions.socials:id,version_id',
            'categories.feedbacks.feedbackSets.versions.gifs:id,version_id',
        ])->findOrFail($id);
        $this->authorizePreview($preview);

        // Bucket child IDs by model class so we can do one IN() per type
        // instead of a giant OR-of-pairs.
        $buckets = [
            \App\Models\newPreview::class => [$preview->id],
            \App\Models\newCategory::class => [],
            \App\Models\newFeedback::class => [],
            \App\Models\newFeedbackSet::class => [],
            \App\Models\newVersion::class => [],
            \App\Models\newBanner::class => [],
            \App\Models\newVideo::class => [],
            \App\Models\newSocial::class => [],
            \App\Models\newGif::class => [],
        ];

        foreach ($preview->categories as $c) {
            $buckets[\App\Models\newCategory::class][] = $c->id;
            foreach ($c->feedbacks as $f) {
                $buckets[\App\Models\newFeedback::class][] = $f->id;
                foreach ($f->feedbackSets as $s) {
                    $buckets[\App\Models\newFeedbackSet::class][] = $s->id;
                    foreach ($s->versions as $v) {
                        $buckets[\App\Models\newVersion::class][] = $v->id;
                        foreach ($v->banners as $b) $buckets[\App\Models\newBanner::class][] = $b->id;
                        foreach ($v->videos as $b)  $buckets[\App\Models\newVideo::class][]  = $b->id;
                        foreach ($v->socials as $b) $buckets[\App\Models\newSocial::class][] = $b->id;
                        foreach ($v->gifs as $b)    $buckets[\App\Models\newGif::class][]    = $b->id;
                    }
                }
            }
        }

        $perPage = (int) ($request->query('per_page', 25));
        if ($perPage <= 0 || $perPage > 200) $perPage = 25;

        $logs = \Spatie\Activitylog\Models\Activity::query()
            ->with('causer:id,name')
            ->where(function ($q) use ($buckets) {
                foreach ($buckets as $type => $ids) {
                    if (empty($ids)) continue;
                    $q->orWhere(function ($qq) use ($type, $ids) {
                        $qq->where('subject_type', $type)->whereIn('subject_id', $ids);
                    });
                }
            })
            ->orderByDesc('id')
            ->paginate($perPage);

        $page = $logs->toArray();
        $page['data'] = $this->withReviewActivity($page['data'], $logs, $preview, $buckets[\App\Models\newFeedback::class]);

        return response()->json($page + ['lookups' => $this->activityLookups($logs->items())]);
    }

    /**
     * History is everything that happened to the preview, so besides the
     * saved edits (activity log) it lists comments and round decisions
     * (approved, delivered, …). Those are merged in for the same stretch of
     * time this page of edits covers, newest first.
     */
    private function withReviewActivity(array $rows, $logs, newPreview $preview, array $roundIds): array
    {
        $items = $logs->items();
        $upper = $logs->currentPage() === 1 ? null : ($items[0]->created_at ?? null);
        $lower = $logs->hasMorePages() ? (end($items)->created_at ?? null) : null;
        $window = function ($q) use ($upper, $lower) {
            if ($upper) $q->where('created_at', '<=', $upper);
            if ($lower) $q->where('created_at', '>', $lower);
        };
        $roundNames = \App\Models\newFeedback::whereIn('id', $roundIds ?: [0])->pluck('name', 'id');

        foreach (\App\Models\RoundEvent::with(['user:id,name', 'guest'])->whereIn('feedback_id', $roundIds ?: [0])->where($window)->get() as $e) {
            $rows[] = [
                'id' => 'round-'.$e->id,
                'kind' => 'round',
                'event' => $e->type,
                'actor' => $e->actorName() ?? 'Someone',
                'round' => $roundNames[$e->feedback_id] ?? 'a round',
                'subject_id' => $e->feedback_id,
                'note' => $e->note,
                'created_at' => $e->created_at?->toJSON(),
            ];
        }

        foreach (\App\Models\Comment::with(['user:id,name', 'guest'])->where('preview_id', $preview->id)->where($window)->get() as $c) {
            $rows[] = [
                'id' => 'comment-'.$c->id,
                'kind' => 'comment',
                'actor' => $c->authorName(),
                'round' => $roundNames[$c->feedback_id] ?? 'a round',
                'creative' => \App\Services\ReviewNotifier::creativeLabel($c),
                'reply' => (bool) $c->parent_id,
                'body' => \Illuminate\Support\Str::limit($c->body, 140),
                'subject_id' => $c->feedback_id,
                'created_at' => $c->created_at?->toJSON(),
            ];
        }

        usort($rows, fn ($a, $b) => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));

        return $rows;
    }

    /**
     * Names for the ids that appear in these log rows, so the History panel
     * can say "Team: added Anna" instead of "team_members: [1] → [1, 4]".
     */
    private function activityLookups(array $rows): array
    {
        $ids = ['users' => [], 'clients' => [], 'palettes' => [], 'bannerSizes' => [], 'videoSizes' => []];

        foreach ($rows as $row) {
            $props = $row->properties ? $row->properties->toArray() : [];
            $isVideo = $row->subject_type === \App\Models\newVideo::class;
            foreach (['old', 'attributes'] as $side) {
                $a = $props[$side] ?? [];
                foreach ((array) ($a['team_members'] ?? []) as $u) $ids['users'][] = (int) $u;
                if (! empty($a['uploader_id'])) $ids['users'][] = (int) $a['uploader_id'];
                foreach (['client_id', 'header_logo_id'] as $k) if (! empty($a[$k])) $ids['clients'][] = (int) $a[$k];
                if (! empty($a['color_palette_id'])) $ids['palettes'][] = (int) $a['color_palette_id'];
                if (! empty($a['size_id'])) $ids[$isVideo ? 'videoSizes' : 'bannerSizes'][] = (int) $a['size_id'];
            }
        }

        $size = fn ($r) => $r->width && $r->height ? "{$r->width}x{$r->height}" : ($r->name ?? "#{$r->id}");

        return [
            'users' => \App\Models\User::whereIn('id', array_unique($ids['users']))->pluck('name', 'id'),
            'clients' => \App\Models\Client::whereIn('id', array_unique($ids['clients']))->pluck('name', 'id'),
            'palettes' => \App\Models\ColorPalette::whereIn('id', array_unique($ids['palettes']))->pluck('name', 'id'),
            'bannerSizes' => \App\Models\BannerSize::whereIn('id', array_unique($ids['bannerSizes']))->get()->mapWithKeys(fn ($r) => [$r->id => $size($r)]),
            'videoSizes' => \App\Models\VideoSize::whereIn('id', array_unique($ids['videoSizes']))->get()->mapWithKeys(fn ($r) => [$r->id => $size($r)]),
        ];
    }
}
