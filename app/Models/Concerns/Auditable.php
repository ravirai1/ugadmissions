<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Writes an audit_logs row whenever the model is created, changed or deleted, by anyone: staff, applicants or
 * the system (queue, scheduler, gateway callbacks). Each row keeps the old and new value of every changed field.
 * Secrets are never stored; only "(changed)" is recorded for them.
 */
trait Auditable
{
    /** Fields never worth a log row on their own (timestamps, counters, login stamps). */
    private static array $auditIgnore = ['updated_at', 'created_at', 'remember_token', 'last_login_at', 'last_login_ip', 'last_checked_at', 'check_count', 'last_activity_at', 'otp_hash', 'otp_expires_at', 'otp_attempts'];

    public static bool $auditing = true;

    protected static function bootAuditable(): void
    {
        static::created(fn (Model $m) => $m->writeAudit('created', [], $m->auditable($m->getAttributes())));
        static::updated(function (Model $m) {
            $new = $m->auditable($m->getChanges());
            if ($new) {
                $m->writeAudit('updated', array_intersect_key($m->auditable($m->getPrevious()), $new), $new);
            }
        });
        static::deleted(fn (Model $m) => $m->writeAudit('deleted', $m->auditable($m->getAttributes()), []));
    }

    /** Short name used in the log, e.g. "application_course". */
    public static function auditName(): string
    {
        return Str::snake(class_basename(static::class));
    }

    private function auditable(array $values): array
    {
        $out = [];
        foreach ($values as $key => $value) {
            if (in_array($key, self::$auditIgnore, true) || (property_exists($this, 'auditExclude') && in_array($key, $this->auditExclude, true))) {
                continue;
            }
            if (self::isSecret($key)) {
                $out[$key] = $value === null ? null : '(changed)';

                continue;
            }
            if (is_string($value) && mb_strlen($value) > 1000) {
                $value = mb_substr($value, 0, 1000).'…';
            }
            $out[$key] = $value;
        }

        return $out;
    }

    private static function isSecret(string $key): bool
    {
        return (bool) preg_match('/password|token|secret|otp|_hash$|api_key|private_key/i', $key);
    }

    private function writeAudit(string $event, array $old, array $new): void
    {
        if (! static::$auditing || ($event === 'updated' && ! $new)) {
            return;
        }
        AuditLog::record(static::auditName().'.'.$event, $this, [], $old ?: null, $new ?: null);
    }
}
