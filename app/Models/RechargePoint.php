<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RechargePoint extends Model
{
    protected $attributes = [
        'commission_type' => 'percent',
        'commission_value' => 0,
        'is_active' => true,
    ];

    protected $fillable = [
        'name',
        'username',
        'phone',
        'commission_type',
        'commission_value',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'commission_value' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function statements(): HasMany
    {
        return $this->hasMany(RechargeStatement::class);
    }

    public function calculateCommission(int $grossAmount): int
    {
        if ($this->commission_type === 'fixed') {
            return min($grossAmount, $this->commission_value);
        }

        // Percent stored as basis points (x100), e.g., 5% = 500.
        return intdiv($grossAmount * $this->commission_value, 10000);
    }
}
