<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class BillingNotice extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['letter_date' => 'date', 'issued_at' => 'datetime', 'customer_snapshot' => 'array',
            'organization_snapshot' => 'array', 'total_amount' => 'decimal:2', 'version' => 'integer'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(BillingNoticeItem::class)->orderBy('water_bill_id');
    }
}
