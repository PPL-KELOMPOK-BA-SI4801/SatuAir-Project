<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillingNoticeItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'amount' => 'decimal:2'];
    }

    public function notice(): BelongsTo
    {
        return $this->belongsTo(BillingNotice::class, 'billing_notice_id');
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(WaterBill::class, 'water_bill_id')->withTrashed();
    }
}
