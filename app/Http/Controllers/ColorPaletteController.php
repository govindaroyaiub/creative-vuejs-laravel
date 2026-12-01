<?php

namespace App\Http\Controllers;

use App\Models\ColorPalette;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Preview themes. A theme is two accents (often a Sanzo Wada combination);
 * the page derives background, cards, text and dark mode from them and shows
 * a live mini review page so the team sees the result before saving.
 */
class ColorPaletteController extends Controller
{
    private const HEX = ['string', 'regex:/^#[0-9a-fA-F]{6}$/'];

    public function index(Request $request)
    {
        $search = trim((string) $request->input('search', ''));

        $palettes = ColorPalette::query()
            ->when($search !== '', fn ($q) => $q->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('primary', 'like', "%{$search}%")
                    ->orWhere('secondary', 'like', "%{$search}%")
                    ->orWhere('wada_no', $search);
            }))
            ->withCount('clients')
            ->orderByDesc('is_default')
            ->orderByDesc('status')
            ->orderBy('name')
            ->get();

        return Inertia::render('ColorPalettes/Index', [
            'colorPalettes' => $palettes,
            'search' => $search,
            'maxActive' => ColorPalette::MAX_ACTIVE,
        ]);
    }

    /** The Wada collection: the book's colours and combinations, and which we already use. */
    public function wada()
    {
        return Inertia::render('ColorPalettes/Wada', [
            'used' => ColorPalette::whereNotNull('wada_no')->get(['id', 'name', 'wada_no', 'status'])
                ->keyBy('wada_no'),
        ]);
    }

    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'wada_no' => ['nullable', 'integer', 'between:1,348'],
            'primary' => ['required', ...self::HEX],
            'secondary' => ['required', ...self::HEX],
            'background' => ['nullable', ...self::HEX],
            'text' => ['nullable', ...self::HEX],
        ];
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());
        // New themes start switched off, so the viewer's picker only changes on purpose.
        $data['status'] = false;

        ColorPalette::create($data);

        return redirect()->route('color-palettes')->with('success', 'Theme created.');
    }

    public function update(Request $request, $id)
    {
        $data = $request->validate($this->rules());
        ColorPalette::findOrFail($id)->update($data);

        return redirect()->route('color-palettes')->with('success', 'Theme updated.');
    }

    public function toggleStatus(Request $request, $id)
    {
        $data = $request->validate(['status' => 'required|boolean']);
        $palette = ColorPalette::findOrFail($id);

        if ($data['status'] && ! $palette->status
            && ColorPalette::where('status', true)->count() >= ColorPalette::MAX_ACTIVE) {
            return back()->withErrors(['status' => 'At most '.ColorPalette::MAX_ACTIVE.' themes can be on at once. Switch one off first.']);
        }
        if (! $data['status'] && $palette->is_default) {
            return back()->withErrors(['status' => 'The default theme stays on. Make another theme the default first.']);
        }

        $palette->update(['status' => $data['status']]);

        return redirect()->route('color-palettes')->with('success', $data['status'] ? 'Theme switched on.' : 'Theme switched off.');
    }

    /** The theme used when a preview and its client have none. Always switched on. */
    public function makeDefault($id)
    {
        $palette = ColorPalette::findOrFail($id);
        DB::transaction(function () use ($palette) {
            ColorPalette::where('is_default', true)->update(['is_default' => false]);
            $palette->update(['is_default' => true, 'status' => true]);
        });

        return redirect()->route('color-palettes')->with('success', "{$palette->name} is now the default theme.");
    }

    public function destroy($id)
    {
        $palette = ColorPalette::findOrFail($id);
        if ($palette->is_default) {
            return back()->withErrors(['status' => 'The default theme cannot be deleted. Make another theme the default first.']);
        }

        // Clients and previews using it fall back to the default theme (FKs set NULL).
        $palette->delete();

        return redirect()->route('color-palettes')->with('success', 'Theme deleted.');
    }
}
