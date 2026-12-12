<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Builder;

class WaterMeter extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'user_id',
        'meter_number',
        'area_id',
        'location',
        'installed_at',
        'status',
        'service_status',
        'service_status_changed_at',
        'service_status_note',
    ];

    public const SERVICE_ACTIVE = 'active';
    public const SERVICE_DISCONNECTED = 'disconnected';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'installed_at' => 'date',
            'service_status_changed_at' => 'datetime',
        ];
    }

    // ==================== Relationships ====================

    /**
     * Relasi: Meter air dimiliki oleh satu user.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Relasi: Meter air berada di satu area.
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * Relasi: Meter air memiliki banyak pembacaan.
     */
    public function readings(): HasMany
    {
        return $this->hasMany(MeterReading::class);
    }

    /**
     * Relasi: Meter air memiliki satu pembacaan terakhir.
     */
    public function latestReading(): HasOne
    {
        return $this->hasOne(MeterReading::class)->latestOfMany('reading_date');
    }

    /** Termasuk pembatalan, agar riwayat tetap dapat dibuka dari daftar PBI-08. */
    public function latestRecordedReading(): HasOne
    {
        return $this->hasOne(MeterReading::class)->withTrashed()->latestOfMany('id');
    }

    public function readingBeforePeriod(string $period): ?MeterReading
    {
        return $this->readings()->where('reading_date', '<', $period.'-01')
            ->orderByDesc('reading_date')->orderByDesc('id')->first();
    }

    /**
     * Relasi: Riwayat pemutusan/penyambungan layanan (PBI-24).
     */
    public function serviceStatusLogs(): HasMany
    {
        return $this->hasMany(ServiceStatusLog::class);
    }

    public function isServiceActive(): bool
    {
        return ($this->service_status ?? self::SERVICE_ACTIVE) === self::SERVICE_ACTIVE;
    }

    // ==================== Scopes ====================

    /**
     * Scope: Filter meter air yang aktif.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }
}
