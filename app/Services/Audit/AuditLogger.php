<?php

namespace App\Services\Audit;

use App\Logging\SensitiveDataProcessor;
use App\Models\AdminActivityLog;
use App\Models\ElectionAuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Single entry point for the administrative audit trail (SRS §18, §19).
 *
 *  - Writes admin_activity_logs (append-only). Election-related entries are
 *    also written to election_audit_logs so each election has its own trail.
 *  - Records actor, actor role, module, action, subject (morph key + id),
 *    old / new values, reason, IP and user agent.
 *  - Old / new values are passed through the logging redaction list, so
 *    passwords, OTPs, tokens and ballot selections can never be stored.
 *  - The tamper-evident hash chain (prev_hash / hash) is added in Phase 26.
 */
final class AuditLogger
{
    public function __construct(private readonly Request $request) {}

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    public function record(
        string $module,
        string $action,
        ?Model $subject = null,
        array $old = [],
        array $new = [],
        ?string $reason = null,
        ?int $electionId = null,
        ?User $actor = null,
    ): AdminActivityLog {
        $actor ??= $this->currentActor();
        $redactor = new SensitiveDataProcessor((array) config('logging.redact_keys', []));

        $common = [
            'actor_user_id' => $actor?->getKey(),
            'actor_role' => $actor?->role?->slug,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'old_value' => $old === [] ? null : $redactor->redact($old),
            'new_value' => $new === [] ? null : $redactor->redact($new),
            'reason' => $reason,
            'ip_address' => $this->request->ip(),
            'user_agent' => Str::limit((string) $this->request->userAgent(), 500, ''),
        ];

        $log = (new AdminActivityLog)->forceFill($common + ['module' => $module, 'election_id' => $electionId]);
        $log->save();

        if ($electionId !== null) {
            (new ElectionAuditLog)->forceFill($common + ['election_id' => $electionId])->save();
        }

        return $log;
    }

    private function currentActor(): ?User
    {
        $user = Auth::guard('admin')->user() ?? Auth::guard('web')->user();

        return $user instanceof User ? $user : null;
    }
}
