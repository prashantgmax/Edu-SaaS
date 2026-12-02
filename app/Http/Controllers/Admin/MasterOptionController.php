<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MasterOptionRequest;
use App\Http\Requests\Admin\StatusRequest;
use App\Models\MasterOption;
use App\Models\Member;
use App\Services\Admin\AdminActionDenied;
use App\Services\ReferenceData\MasterOptionService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Dropdown masters for the registration form (SRS §4.1; masters.manage).
 */
class MasterOptionController extends Controller
{
    public function __construct(private readonly MasterOptionService $masters) {}

    public function index(Request $request): View
    {
        $type = (string) $request->query('type', MasterOption::TYPE_GENDER);
        abort_unless(in_array($type, MasterOption::TYPES, true), 404);

        $column = MasterOption::MEMBER_COLUMNS[$type];
        $usage = Member::query()->whereNotNull($column)->groupBy($column)
            ->selectRaw("{$column} as option_id, count(*) as uses")->pluck('uses', 'option_id');

        return view('admin.masters.index', [
            'type' => $type,
            'types' => MasterOption::TYPES,
            'options' => MasterOption::query()->where('type', $type)->orderBy('sort_order')->orderBy('id')->get(),
            'usage' => $usage,
            'placeholders' => MasterOption::query()->where('is_placeholder', true)->count(),
        ]);
    }

    public function create(string $type): View
    {
        return view('admin.masters.form', ['type' => $type, 'option' => null]);
    }

    public function store(MasterOptionRequest $request, string $type): RedirectResponse
    {
        $this->masters->create($type, $request->validated(), $request->user());

        return redirect()->route('admin.masters.index', ['type' => $type])->with('status', __('admin.masters.created'));
    }

    public function edit(MasterOption $option): View
    {
        return view('admin.masters.form', ['type' => $option->type, 'option' => $option]);
    }

    public function update(MasterOptionRequest $request, MasterOption $option): RedirectResponse
    {
        $this->masters->update($option, $request->validated(), $request->user());

        return redirect()->route('admin.masters.index', ['type' => $option->type])->with('status', __('admin.masters.updated'));
    }

    public function status(StatusRequest $request, MasterOption $option): RedirectResponse
    {
        $active = $request->boolean('active');
        $this->masters->setActive($option, $active, $request->user());

        return redirect()->route('admin.masters.index', ['type' => $option->type])
            ->with('status', __($active ? 'admin.masters.activated' : 'admin.masters.deactivated'));
    }

    public function destroy(Request $request, MasterOption $option): RedirectResponse
    {
        try {
            $this->masters->delete($option, $request->user());
        } catch (AdminActionDenied $e) {
            return back()->with('error', $e->userMessage());
        }

        return redirect()->route('admin.masters.index', ['type' => $option->type])->with('status', __('admin.masters.deleted'));
    }
}
