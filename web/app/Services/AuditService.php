<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Writes the audit trail for sensitive administrative changes.
 * Sensitive attributes are stripped so the log never stores passwords or tokens.
 */
class AuditService
{
    private const REDACT = ['password', 'remember_token', 'token', 'api_token'];

    public function __construct(private readonly Request $request) {}

    public function record(
        string $action,
        ?Model $subject = null,
        array $old = [],
        array $new = [],
        ?User $actor = null,
    ): AuditLog {
        $actor ??= $this->request->user();

        return AuditLog::create([
            'actor_id' => $actor?->getKey(),
            'action' => $action,
            'auditable_type' => $subject ? $subject->getMorphClass() : null,
            'auditable_id' => $subject?->getKey(),
            'old_values' => $this->clean($old) ?: null,
            'new_values' => $this->clean($new) ?: null,
            'ip_address' => $this->request->ip(),
            'user_agent' => mb_substr((string) $this->request->userAgent(), 0, 255),
        ]);
    }

    /** Record only the attributes that actually changed on a model. */
    public function recordChanges(string $action, Model $subject, array $original, ?User $actor = null): ?AuditLog
    {
        $changes = $subject->getChanges();
        unset($changes['updated_at']);

        if ($changes === []) {
            return null;
        }

        $old = array_intersect_key($original, $changes);

        return $this->record($action, $subject, $old, $changes, $actor);
    }

    private function clean(array $values): array
    {
        return collect($values)->except(self::REDACT)->all();
    }
}
