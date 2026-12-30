<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One item on the public CUET page: a news update, an important date or a useful link.
 */
class CuetUpdate extends Model
{
    use Auditable;

    public const NEWS = 'news';

    public const DATE = 'date';

    public const ADVISORY = 'advisory';

    public const RESULT = 'result';

    public const LINK = 'link';

    public const CATEGORIES = [
        self::NEWS => 'Latest news',
        self::DATE => 'Important date',
        self::ADVISORY => 'Advisory',
        self::RESULT => 'Result / score',
        self::LINK => 'Useful link',
    ];

    public const SOURCES = [
        'college' => "St. Stephen's College",
        'du' => 'University of Delhi (CSAS)',
        'nta' => 'NTA (CUET-UG)',
        'ugc' => 'UGC / Ministry of Education',
    ];

    protected $fillable = ['category', 'title', 'body', 'event_date', 'event_date_label', 'link_url', 'link_label', 'source', 'is_published', 'is_pinned', 'published_at', 'created_by'];

    protected function casts(): array
    {
        return ['event_date' => 'date', 'is_published' => 'boolean', 'is_pinned' => 'boolean', 'published_at' => 'datetime'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('is_published', true);
    }

    /** Marked "New" for a week after publishing. */
    public function isNew(): bool
    {
        return (bool) $this->published_at?->gt(now()->subDays(7));
    }

    /** For important dates: done, today or upcoming. */
    public function dateState(): ?string
    {
        if (! $this->event_date) {
            return null;
        }

        return match (true) {
            $this->event_date->isToday() => 'today',
            $this->event_date->isPast() => 'done',
            default => 'upcoming',
        };
    }

    public function dateText(): string
    {
        return $this->event_date_label ?: ($this->event_date?->format('d M Y') ?? 'To be announced');
    }
}
