<?php

namespace Tests\Support;

use App\Models\Election;
use App\Services\Admin\AdminActionDenied;
use App\Services\Approvals\ApprovableAction;
use App\Services\Approvals\ApprovalContext;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * Test-only action (no election action exists before Phase 13): changes an
 * election's English name under one of the catalog keys and records how it
 * was called.
 */
final class RenameElectionAction implements ApprovableAction
{
    /** @var list<array{maker: int, checker: ?int, reason: string}> */
    public array $executions = [];

    public ?string $failWith = null;

    /** Simulates rules that changed between request and approval. */
    public ?string $normalizeTo = null;

    public function __construct(private readonly string $key = 'voter_list_freeze') {}

    public function key(): string
    {
        return $this->key;
    }

    public function subjectClass(): string
    {
        return Election::class;
    }

    public function electionId(Model $subject): ?int
    {
        return $subject->getKey();
    }

    public function label(Model $subject): string
    {
        return 'Election '.$subject->code;
    }

    public function state(Model $subject): array
    {
        return ['status' => $subject->status, 'name_en' => $subject->name_en, 'voting_starts_at' => $subject->voting_starts_at];
    }

    public function validate(Model $subject, array $proposed): array
    {
        $name = trim((string) ($proposed['name_en'] ?? ''));
        if ($name === '') {
            throw new AdminActionDenied('approvals.errors.unknown_action');
        }

        return ['name_en' => $this->normalizeTo ?? $name];
    }

    public function changes(array $before, array $proposed): array
    {
        return [['label' => 'Name', 'old' => $before['name_en'] ?? null, 'new' => $proposed['name_en'] ?? null]];
    }

    public function execute(Model $subject, array $proposed, ApprovalContext $context): void
    {
        $subject->forceFill(['name_en' => $proposed['name_en']])->save();
        $this->executions[] = ['maker' => $context->maker->getKey(), 'checker' => $context->checker?->getKey(), 'reason' => $context->reason];

        if ($this->failWith === 'denied') {
            throw new AdminActionDenied('approvals.errors.subject_missing');
        }
        if ($this->failWith === 'crash') {
            throw new RuntimeException('boom');
        }
    }
}
