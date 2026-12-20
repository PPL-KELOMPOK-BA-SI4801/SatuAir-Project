<?php

namespace App\Models\Concerns;

trait DefinesAttributeConfiguration
{
    abstract protected static function attributeConfigurationKey(): string;

    public function getFillable(): array
    {
        return config(static::attributeConfigurationKey() . '.fillable', []);
    }

    protected function casts(): array
    {
        return config(static::attributeConfigurationKey() . '.casts', []);
    }
}
