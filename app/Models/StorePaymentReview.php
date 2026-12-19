<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سجل طلبات اعتماد المتجر للدفع الإلكتروني وقرارات المنصة فيها (TAS-2774) */
class StorePaymentReview extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['online_store_id', 'action', 'reason', 'user_id', 'platform_admin_id'];

    public function store(): BelongsTo
    {
        return $this->belongsTo(OnlineStore::class, 'online_store_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'platform_admin_id');
    }
}
