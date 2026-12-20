<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Amenity;
use App\Models\City;
use App\Models\Page;
use App\Models\VenueCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Content pages, and the lists owners and customers choose from: venue types, cities and amenities. */
class ContentController extends Controller
{
    /** list => [model, name of one, extra column, its label] */
    public const LISTS = [
        'types' => [VenueCategory::class, 'venue type', 'sort_order', 'Position'],
        'cities' => [City::class, 'city', 'division', 'Division'],
        'amenities' => [Amenity::class, 'amenity', null, null],
    ];

    public function pages(): View
    {
        return view('admin.content.pages', ['saved' => Page::with('editor')->get()->keyBy('slug')]);
    }

    public function editPage(string $page): View
    {
        return view('admin.content.page', ['page' => Page::forSlug($page)]);
    }

    public function updatePage(Request $request, string $page): RedirectResponse
    {
        $page = Page::forSlug($page);
        $page->body = $request->validate(['body' => ['required', 'string', 'max:20000']])['body'];
        $page->forceFill(['updated_by' => $request->user()->id])->save();
        ActivityLog::record('page.updated', $page, ['page' => $page->title()]);

        return redirect()->route('admin.content.pages.edit', $page->slug)->with('status', $page->title().' saved. It is already on the website.');
    }

    public function index(string $list): View
    {
        [$model, $one, $extra, $extraLabel] = self::LISTS[$list];

        return view('admin.content.list', [
            'list' => $list, 'one' => $one, 'extra' => $extra, 'extraLabel' => $extraLabel,
            'items' => $model::withCount('venues')->orderByDesc('is_active')->when($list === 'types', fn ($q) => $q->orderBy('sort_order'))->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, string $list): RedirectResponse
    {
        [$model, $one, $extra] = self::LISTS[$list];
        $data = $this->validated($request, $list);

        $slug = $base = Str::slug($data['name']) ?: Str::slug($one);
        for ($i = 2; $model::where('slug', $slug)->exists(); $i++) {
            $slug = "$base-$i";
        }
        $item = $model::create([...$data, 'slug' => $slug, 'is_active' => true]);
        ActivityLog::record(Str::snake($one).'.added', $item, ['name' => $item->name]);

        return redirect()->route('admin.content.index', $list)->with('status', $item->name.' added.');
    }

    /** Nothing is deleted, because venues may use it: switched off, it can't be chosen any more. */
    public function update(Request $request, string $list, int $id): RedirectResponse
    {
        [$model, $one] = self::LISTS[$list];
        $item = $model::findOrFail($id);
        $item->update([...$this->validated($request, $list, $id), 'is_active' => $request->boolean("active_$id")]);
        if ($changes = array_diff(array_keys($item->getChanges()), ['updated_at'])) {
            ActivityLog::record(Str::snake($one).'.updated', $item, ['name' => $item->name, 'changed' => array_values($changes)]);
        }

        return redirect()->route('admin.content.index', $list)->with('status', $item->name.' saved.');
    }

    /** The rows of a list have fields like name_5; the form to add one has name and extra. */
    private function validated(Request $request, string $list, ?int $id = null): array
    {
        [$model, , $extra, $extraLabel] = self::LISTS[$list];
        $suffix = $id ? "_$id" : '';
        $data = $request->validate([
            "name$suffix" => ['required', 'string', 'max:100', Rule::unique($model, 'name')->ignore($id)],
            "extra$suffix" => match ($extra) {
                'sort_order' => ['required', 'integer', 'between:0,999'],
                'division' => ['nullable', 'string', 'max:50'],
                default => ['exclude'],
            },
        ], ["name$suffix.unique" => 'This name is already in the list.'], ["name$suffix" => 'name', "extra$suffix" => strtolower((string) $extraLabel)]);

        return ['name' => $data["name$suffix"], ...($extra ? [$extra => $data["extra$suffix"] ?? null] : [])];
    }
}
