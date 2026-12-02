<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Election;
use App\Models\ElectionResult;
use App\Support\ApiResponse;
use App\Support\Elections\ElectionResults;
use Illuminate\Http\JsonResponse;

/**
 * /api/v1/results — published election results (SRS §12, §24). Public, as
 * the website's results page.
 */
class ResultController extends Controller
{
    public function index(): JsonResponse
    {
        $elections = ElectionResults::published()->paginate(20);

        return ApiResponse::success(
            collect($elections->items())->map(fn (Election $election): array => [
                'code' => $election->code, 'name' => (string) $election->localized('name'), 'result_at' => $election->result_at?->toIso8601ZuluString(),
            ])->all(),
            meta: ['current_page' => $elections->currentPage(), 'last_page' => $elections->lastPage(), 'total' => $elections->total()],
        );
    }

    public function show(string $code): JsonResponse
    {
        $election = ElectionResults::published()->where('code', $code)->firstOrFail();
        $eligible = ElectionResults::eligible($election);

        return ApiResponse::success([
            'code' => $election->code,
            'name' => (string) $election->localized('name'),
            'eligible_voters' => $eligible,
            'posts' => ElectionResults::contests($election)->map(fn (array $row): array => [
                'post' => (string) $row['contest']->position?->localized('name'),
                'seats' => $row['contest']->seats,
                'votes_cast' => $row['voted'],
                'turnout' => ElectionResults::turnout($row['voted'], $eligible),
                'candidates' => $row['results']->map(fn (ElectionResult $r): array => [
                    'name' => (string) $r->candidate?->nomination?->snapshot_member_name,
                    'votes' => $r->votes, 'rank' => $r->rank, 'elected' => $r->is_winner,
                    'decided_by' => $r->is_winner && $r->tie_status === ElectionResult::TIE_RESOLVED ? 'authorized_decision' : null,
                ])->values()->all(),
            ])->values()->all(),
        ]);
    }
}
