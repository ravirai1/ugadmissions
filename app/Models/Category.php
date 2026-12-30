<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    use Auditable;

    public const CHRISTIAN = 'CHRISTIAN';

    protected $fillable = ['code', 'name', 'parent_code', 'certificate_label', 'is_active', 'sort'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
