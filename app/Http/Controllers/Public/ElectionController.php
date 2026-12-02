<?php

namespace App\Http\Controllers\Public;

use App\Enums\ElectionStatus;
use App\Http\Controllers\Controller;
use App\Models\Election;
use App\Support\Elections\MemberElections;
use Illuminate\Contracts\View\View;

/**
 * Public pages "Elections" and "Election Schedule" (SRS §15): announced
 * elections only — a Draft does not exist for the public. Candidates (Phase
 * 15) and results (Phase 19) are added there.
 */
class ElectionController extends Controller
{
    public function index(): View
    {
        return view('public.elections.index', [
            'elections' => Election::query()->where('status', '!=', ElectionStatus::Draft)->orderByDesc('published_at')->orderByDesc('id')->paginate(20),
        ]);
    }

    public function schedule(): View
    {
        return view('public.elections.schedule', ['elections' => MemberElections::available()->get()]);
    }

    public function show(string $code): View
    {
        return view('public.elections.show', [
            'election' => Election::query()->with('positions.position')->where('status', '!=', ElectionStatus::Draft)->where('code', $code)->firstOrFail(),
        ]);
    }
}
