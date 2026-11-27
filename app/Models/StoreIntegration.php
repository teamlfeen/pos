<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ربط متجر خارجي (زد، سلة) بمتجر محلي */
class StoreIntegration extends Model
{
    public const PROVIDERS = ['zid' => 'زد', 'salla' => 'سلة'];

    public const STATUSES = ['pending' => 'بانتظار الربط', 'connected' => 'مربوط', 'error' => 'خطأ', 'disconnected' => 'مفصول'];

    protected $guarded = ['id'];

    protected $hidden = ['credentials', 'oauth_state'];

    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array',
            'token_expires_at' => 'datetime',
            'last_stock_sync_at' => 'datetime',
            'last_order_at' => 'datetime',
            'import_orders' => 'boolean',
            'sync_stock' => 'boolean',
        ];
    }

    public function connected(): bool
    {
        return $this->status === 'connected' && ! empty($this->credentials);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(OnlineStore::class, 'online_store_id');
    }

    public function settlementAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'settlement_account_id');
    }
}
