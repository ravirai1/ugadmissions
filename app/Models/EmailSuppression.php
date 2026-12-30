<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/** An address that Amazon SES said bounced permanently or complained. We stop emailing it to protect the SES account. */
class EmailSuppression extends Model
{
    use Auditable;

    public const REASONS = ['bounce' => 'Bounced (address does not exist)', 'complaint' => 'Marked as spam', 'manual' => 'Added by staff'];

    protected $fillable = ['email', 'reason', 'detail', 'ses_message_id'];

    protected function casts(): array
    {
        return ['last_blocked_at' => 'datetime'];
    }

    public static function normalise(string $email): string
    {
        return strtolower(trim($email));
    }

    public static function isSuppressed(string $email): bool
    {
        return in_array(static::normalise($email), static::cached(), true);
    }

    /** @return string[] */
    public static function cached(): array
    {
        return Cache::remember('mail.suppressed', 300, fn () => static::pluck('email')->all());
    }

    public static function add(string $email, string $reason, ?string $detail = null, ?string $messageId = null): self
    {
        $row = static::updateOrCreate(['email' => static::normalise($email)], [
            'reason' => $reason, 'detail' => $detail ? mb_substr($detail, 0, 500) : null, 'ses_message_id' => $messageId,
        ]);

        return $row;
    }

    protected static function booted(): void
    {
        $forget = fn () => Cache::forget('mail.suppressed');
        static::saved($forget);
        static::deleted($forget);
    }
}
