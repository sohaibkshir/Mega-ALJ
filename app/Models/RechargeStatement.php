<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RechargeStatement extends Model
{
    protected $attributes = [
        'paid_amount' => 0,
        'status' => 'pending',
    ];

    protected $fillable = [
        'recharge_point_id',
        'month',
        'gross_amount',
        'commission_amount',
        'net_amount',
        'paid_amount',
        'status',
        'paid_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'gross_amount' => 'integer',
            'commission_amount' => 'integer',
            'net_amount' => 'integer',
            'paid_amount' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    public function rechargePoint(): BelongsTo
    {
        return $this->belongsTo(RechargePoint::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(RechargePayment::class);
    }

    public function remainingAmount(): int
    {
        return max(0, $this->net_amount - $this->paid_amount);
    }

    public function claimMessage(): string
    {
        $net = number_format($this->net_amount / 1000, 3);
        $gross = number_format($this->gross_amount / 1000, 3);
        $comm = number_format($this->commission_amount / 1000, 3);

        return "كشف شحن شهر {$this->month} — {$this->rechargePoint->name}\n"
            ."الإجمالي: {$gross} د.ل | العمولة: {$comm} د.ل\n"
            ."المبلغ المطلوب سداده: {$net} د.ل";
    }
}
