<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApplicationDocument extends Model
{
    use Auditable;

    protected $fillable = ['application_id', 'query_id', 'appeal_id', 'type', 'path', 'stored_name', 'original_name', 'mime', 'size', 'sha256', 'is_current', 'status'];

    protected function casts(): array
    {
        return ['is_current' => 'boolean'];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }
}
