<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TariffCategory extends Model
{
    protected $guarded = [];

    public function tariffs(): HasMany
    {
        return $this->hasMany(CustomerGroupTariff::class, 'customer_group_id')->orderBy('min_usage');
    }
}
