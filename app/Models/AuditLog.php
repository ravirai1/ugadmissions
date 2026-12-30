<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * One table for every action: staff actions (exports, settings, logins ...) and every create / change / delete of
 * admissions data by staff, applicants or the system, with old and new values. Rows cannot be edited or deleted.
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    public const STAFF = 'staff';

    public const APPLICANT = 'applicant';

    public const SYSTEM = 'system';

    public const ACTORS = [self::STAFF => 'Staff', self::APPLICANT => 'Applicant', self::SYSTEM => 'System'];

    protected $fillable = ['admin_id', 'user_id', 'actor_type', 'application_id', 'action', 'subject_type', 'subject_id', 'meta', 'old_values', 'new_values', 'ip', 'url', 'user_agent'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'old_values' => 'array', 'new_values' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log entries cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Audit log entries cannot be deleted.'));
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public static function record(string $action, ?Model $subject = null, array $meta = [], ?array $old = null, ?array $new = null): self
    {
        $admin = auth('admin')->id();
        $user = $admin ? null : auth('web')->id();
        if (! $admin && ! $user && $subject instanceof User) {
            $user = $subject->getKey(); // registration, email verification, password reset: the applicant acting on their own account
        }
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        return static::create([
            'admin_id' => $admin,
            'user_id' => $user,
            'actor_type' => $admin ? self::STAFF : ($user ? self::APPLICANT : self::SYSTEM),
            'application_id' => self::applicationOf($subject),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'meta' => $meta ?: null,
            'old_values' => $old,
            'new_values' => $new,
            'ip' => $request?->ip(),
            'url' => $request ? mb_substr($request->method().' '.$request->path(), 0, 255) : null,
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
        ]);
    }

    private static function applicationOf(?Model $subject): ?int
    {
        return match (true) {
            $subject instanceof Application => $subject->getKey(),
            $subject === null => null,
            default => $subject->getAttribute('application_id') ?: ($subject instanceof InterviewMark ? CallLetter::whereKey($subject->call_letter_id)->value('application_id') : null),
        };
    }

    /** "Staff: Name (role)", "Applicant: Name" or "System". */
    public function actorLabel(): string
    {
        return match ($this->actor_type) {
            self::STAFF => 'Staff: '.($this->admin?->name ?? '#'.$this->admin_id).($this->admin ? ' ('.$this->admin->role.')' : ''),
            self::APPLICANT => 'Applicant: '.($this->user?->name ?? '#'.$this->user_id),
            default => $this->admin_id ? 'Staff: '.$this->admin?->name : 'System',
        };
    }

    public function subjectLabel(): string
    {
        return $this->subject_type ? class_basename($this->subject_type).' #'.$this->subject_id : '';
    }

    /** field => [old, new] for display. */
    public function changes(): array
    {
        $keys = array_unique(array_merge(array_keys($this->old_values ?? []), array_keys($this->new_values ?? [])));

        return collect($keys)->mapWithKeys(fn ($k) => [$k => [self::show($this->old_values[$k] ?? null), self::show($this->new_values[$k] ?? null)]])->all();
    }

    public static function show(mixed $v): string
    {
        return match (true) {
            $v === null => '–',
            is_bool($v) => $v ? 'Yes' : 'No',
            is_array($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            default => (string) $v,
        };
    }

    public function scopeForApplication(Builder $q, int $id): Builder
    {
        return $q->where('application_id', $id);
    }
}
