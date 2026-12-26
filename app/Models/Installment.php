<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Installment extends Model
{
    protected $attributes = [
        'paid_amount' => 0,
        'status' => 'pending',
    ];

    protected $fillable = [
        'sale_id',
        'due_date',
        'amount',
        'paid_amount',
        'paid_at',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'amount' => 'integer',
            'paid_amount' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function remainingAmount(): int
    {
        return max(0, $this->amount - $this->paid_amount);
    }
}
