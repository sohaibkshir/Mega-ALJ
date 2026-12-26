<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $attributes = [
        'min_stock' => 0,
        'is_active' => true,
    ];

    protected $fillable = [
        'name',
        'unit',
        'price',
        'cost',
        'max_discount',
        'min_stock',
        'is_active',
    ];

    protected $hidden = [
        'cost',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'cost' => 'integer',
            'max_discount' => 'integer',
            'min_stock' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function custodyItems(): HasMany
    {
        return $this->hasMany(CustodyItem::class);
    }

    public function currentStock(): int
    {
        return (int) $this->stockMovements()->sum('qty');
    }
}
