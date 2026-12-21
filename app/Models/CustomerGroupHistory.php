<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerGroupHistory extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['effective_period' => 'date', 'end_period' => 'date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function oldGroup(): BelongsTo
    {
        return $this->belongsTo(TariffCategory::class, 'old_group_id');
    }

    public function newGroup(): BelongsTo
    {
        return $this->belongsTo(TariffCategory::class, 'new_group_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
