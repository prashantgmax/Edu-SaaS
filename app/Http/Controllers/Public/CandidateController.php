<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Candidate;
use App\Models\Election;
use App\Services\Files\PrivateFileStore;
use App\Support\Elections\CandidateList;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Public "Candidate List" (SRS §9.3, §15): only published final lists, and of
 * a candidate only the fields on the allow-list (BD-09).
 */
class CandidateController extends Controller
{
    public function index(): View
    {
        return view('public.candidates.index', ['elections' => $this->published()->orderByDesc('id')->paginate(20)]);
    }

    public function show(string $code): View
    {
        $election = $this->published()->where('code', $code)->firstOrFail();

        return view('public.candidates.show', [
            'election' => $election,
            'contests' => CandidateList::contests($election),
            'fields' => CandidateList::publicFields(),
        ]);
    }

    public function photo(string $code, int $candidate, PrivateFileStore $files): StreamedResponse
    {
        abort_unless(in_array('photo', CandidateList::publicFields(), true), 404);

        $election = $this->published()->where('code', $code)->firstOrFail();
        $row = Candidate::query()->with('nomination.snapshotPhoto')->where('election_id', $election->getKey())
            ->where('status', Candidate::STATUS_APPROVED)->whereNotNull('published_at')->findOrFail($candidate);
        abort_if($row->nomination?->snapshotPhoto === null, 404);

        return $files->response($row->nomination->snapshotPhoto);
    }

    /**
     * @return Builder<Election>
     */
    private function published(): Builder
    {
        return Election::query()->whereIn('status', CandidateList::publishedStatuses());
    }
}
