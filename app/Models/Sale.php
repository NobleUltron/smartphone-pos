<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    protected $fillable = [
        'user_id', 
        'customer_id', 
        'total_amount', 
        'discount', 
        'trade_in_value', 
        'trade_in_device', 
        'trade_in_imei_id',
        'final_amount', 
        'payment_method', 
        'payment_status', 
        'collection_status',
        'collected_at',
        'collected_by',
        'tendered_amount',
        'sale_date', 
        'cash_drawer_id',
        'repair_id'
    ];

    protected $casts = [
        'sale_date' => 'datetime',
        'collected_at' => 'datetime',
    ];

    public function collectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function cashDrawer(): BelongsTo
    {
        return $this->belongsTo(CashDrawer::class);
    }

    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function layawayPayments(): HasMany
    {
        return $this->hasMany(LayawayPayment::class);
    }

    public function repair(): BelongsTo
    {
        return $this->belongsTo(Repair::class);
    }

    public function dealerItem(): HasMany
    {
        return $this->hasMany(DealerItem::class);
    }
}
