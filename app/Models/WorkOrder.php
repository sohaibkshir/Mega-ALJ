<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkOrder extends Model
{
    protected $attributes = [
        'type' => 'maintenance',
        'status' => 'open',
    ];

    protected $fillable = [
        'complaint_id',
        'customer_id',
        'contract_no',
        'customer_name',
        'phone',
        'type',
        'technician_name',
        'description',
        'status',
        'created_by',
        'closed_by',
        'closed_at',
        'technician_report',
    ];

    protected function casts(): array
    {
        return [
            'closed_at' => 'datetime',
        ];
    }

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function whatsappMessage(): string
    {
        $typeLabel = $this->type === 'installation' ? 'تركيب جديد' : 'صيانة';
        $contract = $this->contract_no ?: '—';
        $phone = $this->phone ?: '—';

        return "أمر عمل #{$this->id} ({$typeLabel})\n"
            ."الفني: {$this->technician_name}\n"
            ."المشترك: {$this->customer_name} | العقد: {$contract}\n"
            ."الهاتف: {$phone}\n"
            ."التفاصيل: {$this->description}";
    }
}
