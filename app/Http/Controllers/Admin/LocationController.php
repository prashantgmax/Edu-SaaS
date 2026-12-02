<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LocationRequest;
use App\Http\Requests\Admin\StatusRequest;
use App\Models\Location;
use App\Services\Admin\AdminActionDenied;
use App\Services\ReferenceData\LocationService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Location Master — address reference only (C-02; locations.manage).
 * Browse state → district → PIN code, or search by name / PIN.
 */
class LocationController extends Controller
{
    public function __construct(private readonly LocationService $locations) {}

    public function index(Request $request): View
    {
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 150);
        $parent = $request->filled('parent') ? Location::query()->findOrFail((int) $request->query('parent')) : null;
        abort_if($parent?->level === Location::LEVEL_PIN_CODE, 404);

        $query = Location::query()->withCount('children')->with('parent.parent');

        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn (Builder $q) => $q->where('name_en', 'like', $like)
                ->orWhere('name_hi', 'like', $like)
                ->orWhere('code', 'like', $like));
        } else {
            $query->where('level', Location::levelUnder($parent))
                ->when($parent === null, fn (Builder $q) => $q->whereNull('parent_id'), fn (Builder $q) => $q->where('parent_id', $parent->id));
        }

        return view('admin.locations.index', [
            'parent' => $parent,
            'trail' => $parent?->ancestry() ?? [],
            'search' => $search,
            'locations' => $query->orderBy('level')->orderBy('name_en')->paginate(50)->withQueryString(),
            'childLevel' => Location::levelUnder($parent),
        ]);
    }

    public function create(Request $request): View
    {
        $parent = $request->filled('parent') ? Location::query()->findOrFail((int) $request->query('parent')) : null;
        $level = Location::levelUnder($parent);
        abort_if($level === null, 404);

        return view('admin.locations.form', ['location' => null, 'parent' => $parent, 'level' => $level]);
    }

    public function store(LocationRequest $request): RedirectResponse
    {
        $parent = $request->parentLocation();

        try {
            $this->locations->create($parent, $request->validated(), $request->user());
        } catch (AdminActionDenied $e) {
            return back()->withInput()->with('error', $e->userMessage());
        }

        return redirect()->route('admin.locations.index', array_filter(['parent' => $parent?->id]))
            ->with('status', __('admin.locations.created'));
    }

    public function edit(Location $location): View
    {
        abort_if($location->level === Location::LEVEL_PIN_CODE, 404);

        return view('admin.locations.form', ['location' => $location, 'parent' => $location->parent, 'level' => $location->level]);
    }

    public function update(LocationRequest $request, Location $location): RedirectResponse
    {
        try {
            $this->locations->update($location, $request->validated(), $request->user());
        } catch (AdminActionDenied $e) {
            return back()->withInput()->with('error', $e->userMessage());
        }

        return redirect()->route('admin.locations.index', array_filter(['parent' => $location->parent_id]))
            ->with('status', __('admin.locations.updated'));
    }

    public function status(StatusRequest $request, Location $location): RedirectResponse
    {
        $active = $request->boolean('active');
        $this->locations->setActive($location, $active, $request->user());

        return back()->with('status', __($active ? 'admin.locations.activated' : 'admin.locations.deactivated'));
    }

    public function destroy(Request $request, Location $location): RedirectResponse
    {
        try {
            $this->locations->delete($location, $request->user());
        } catch (AdminActionDenied $e) {
            return back()->with('error', $e->userMessage());
        }

        return redirect()->route('admin.locations.index', array_filter(['parent' => $location->parent_id]))
            ->with('status', __('admin.locations.deleted'));
    }
}
