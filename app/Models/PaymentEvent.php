<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentEvent extends Model
{
    public const UPDATED_AT = null;

    /** How each update reached us, in words an applicant understands. */
    public const SOURCES = [
        'initiate' => 'Payment started, sent to the payment gateway',
        'redirect' => 'Reply from the gateway when you returned to this site',
        'push' => 'Gateway server notification (push)',
        'applicant' => 'Status check by you',
        'admin' => 'Status check by the College',
        'reconcile' => 'Automatic status check',
    ];

    protected $fillable = ['payment_id', 'source', 'status', 'detail', 'admin_id', 'ip'];

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class);
    }
}
