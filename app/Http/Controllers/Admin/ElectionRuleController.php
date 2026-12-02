<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ElectionRulesRequest;
use App\Models\Election;
use App\Models\ElectionRule;
use App\Services\Admin\AdminActionDenied;
use App\Services\Elections\ElectionService;
use App\Support\Elections\ElectionLocks;
use App\Support\Elections\ElectionRules;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * Election rules (SRS §8.3). Route middleware: ElectionPolicy::manageRules.
 */
class ElectionRuleController extends Controller
{
    public function edit(Election $election): View
    {
        $rules = ElectionRule::query()->where('election_id', $election->getKey())->get();

        return view('admin.elections.rules', [
            'election' => $election->load('positions.position'),
            'values' => $rules->whereNull('election_position_id')->pluck('value', 'rule_key'),
            'postTexts' => $rules->where('rule_key', ElectionRules::CANDIDATE_ELIGIBILITY)->whereNotNull('election_position_id')->pluck('value', 'election_position_id'),
            'locked' => array_map(fn (array $definition): bool => ElectionLocks::isLocked($election, $definition['lock']), ElectionRules::CATALOG),
        ]);
    }

    public function update(ElectionRulesRequest $request, Election $election, ElectionService $elections): RedirectResponse
    {
        $values = $request->ruleValues();
        $posts = $request->postTexts();

        try {
            // All or nothing.
            DB::transaction(function () use ($values, $posts, $election, $elections, $request): void {
                foreach ($values as $key => $value) {
                    $elections->setRule($election, $key, $value, null, $request->user());
                }
                foreach ($posts as $id => $text) {
                    $elections->setRule($election, ElectionRules::CANDIDATE_ELIGIBILITY, $text, $election->positions()->findOrFail($id), $request->user());
                }
            });
        } catch (AdminActionDenied $e) {
            return redirect()->route('admin.elections.rules.edit', $election)->withInput()->with('error', $e->userMessage());
        }

        return redirect()->route('admin.elections.show', $election)->with('status', __('elections.rules_saved'));
    }
}
