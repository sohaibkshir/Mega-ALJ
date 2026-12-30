<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustodyItem extends Model
{
    public $timestamps = false;

    protected $attributes = [
        'consumed_qty' => 0,
        'returned_qty' => 0,
        'sold_qty' => 0,
    ];

    protected $fillable = [
        'custody_id',
        'product_id',
        'qty',
        'consumed_qty',
        'returned_qty',
        'sold_qty',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'consumed_qty' => 'integer',
            'returned_qty' => 'integer',
            'sold_qty' => 'integer',
        ];
    }

    public function custody(): BelongsTo
    {
        return $this->belongsTo(Custody::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function remainingQty(): int
    {
        return max(0, $this->qty - $this->consumed_qty - $this->returned_qty - $this->sold_qty);
    }
}
