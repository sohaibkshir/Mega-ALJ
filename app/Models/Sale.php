<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Sale extends Model
{
    protected $attributes = [
        'payment_type' => 'immediate',
        'down_payment' => 0,
        'is_new_installation' => false,
    ];

    protected $fillable = [
        'invoice_no',
        'custody_item_id',
        'customer_id',
        'contract_no',
        'customer',
        'technician_name',
        'user_id',
        'approved_by',
        'approved_at',
        'cancelled_by',
        'cancelled_at',
        'cancel_reason',
        'method',
        'payment_type',
        'status',
        'total',
        'down_payment',
        'is_new_installation',
    ];

    protected function casts(): array
    {
        return [
            'invoice_no' => 'integer',
            'total' => 'integer',
            'down_payment' => 'integer',
            'is_new_installation' => 'boolean',
            'approved_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function custodyItem(): BelongsTo
    {
        return $this->belongsTo(CustodyItem::class);
    }

    public function customerRecord(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function installments(): HasMany
    {
        return $this->hasMany(Installment::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
