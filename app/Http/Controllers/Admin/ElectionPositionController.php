<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Position;
use App\Services\Admin\AdminActionDenied;
use App\Services\Elections\ElectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Posts and seats of an election (SRS §8.3). Route middleware:
 * ElectionPolicy::managePositions.
 */
class ElectionPositionController extends Controller
{
    public function __construct(private readonly ElectionService $elections) {}

    public function store(Request $request, Election $election): RedirectResponse
    {
        $data = $this->validated($request, ['position_id' => ['required', 'integer', 'exists:positions,id']]);

        return $this->attempt($election, fn () => $this->elections->addPosition($election, Position::query()->findOrFail((int) $data['position_id']),
            (int) $data['seats'], (int) $data['max_selections'], (int) $data['sort_order'], $request->user()), 'elections.positions.added');
    }

    public function update(Request $request, Election $election, int $position): RedirectResponse
    {
        $contest = $this->own($election, $position);
        $data = $this->validated($request);

        return $this->attempt($election, fn () => $this->elections->updatePosition($contest,
            (int) $data['seats'], (int) $data['max_selections'], (int) $data['sort_order'], $request->user()), 'elections.positions.updated');
    }

    public function destroy(Request $request, Election $election, int $position): RedirectResponse
    {
        $contest = $this->own($election, $position);

        return $this->attempt($election, fn () => $this->elections->removePosition($contest, $request->user()), 'elections.positions.removed');
    }

    /**
     * A post of another election does not exist here.
     */
    private function own(Election $election, int $position): ElectionPosition
    {
        return ElectionPosition::query()->with('election')->where('election_id', $election->getKey())->findOrFail($position);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function validated(Request $request, array $extra = []): array
    {
        return $request->validate($extra + [
            'seats' => ['required', 'integer', 'between:1,255'],
            'max_selections' => ['required', 'integer', 'between:1,255', 'lte:seats'],
            'sort_order' => ['required', 'integer', 'between:0,65535'],
        ], [], [
            'position_id' => __('elections.positions.post'),
            'seats' => __('elections.positions.seats'),
            'max_selections' => __('elections.positions.max_selections'),
            'sort_order' => __('admin.common.sort_order'),
        ]);
    }

    private function attempt(Election $election, callable $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (AdminActionDenied $e) {
            return redirect()->route('admin.elections.show', $election)->withInput()->with('error', $e->userMessage());
        }

        return redirect()->route('admin.elections.show', $election)->with('status', __($success));
    }
}
