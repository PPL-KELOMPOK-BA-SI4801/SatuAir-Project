<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
<<<<<<< Updated upstream
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\DefinesAttributeConfiguration;
=======
use Illuminate\Database\Eloquent\SoftDeletes;
>>>>>>> Stashed changes

class WaterBill extends Model
{
    use HasFactory, DefinesAttributeConfiguration;

<<<<<<< Updated upstream
    protected static function attributeConfigurationKey(): string
=======
    public const STATUS_UNPAID = 'unpaid';
    public const STATUS_PAID = 'paid';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'user_id',
        'water_meter_id',
        'billing_period',
        'previous_reading',
        'current_reading',
        'usage_m3',
        'rate_per_m3',
        'admin_fee',
        'total_amount',
        'due_date',
        'status',
        'year',
        'created_by',
        'meter_reading_id',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
>>>>>>> Stashed changes
    {
        return 'model_attributes.water_bill';
    }

    // ==================== Relationships ====================

    /**
     * Relasi: Tagihan dimiliki oleh satu user.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Relasi: Tagihan terkait dengan satu meter air.
     */
    public function waterMeter(): BelongsTo
    {
        return $this->belongsTo(WaterMeter::class);
    }

    /**
     * Relasi: Tagihan memiliki satu pembayaran.
     */
    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    /**
     * Relasi: Tagihan dibuat oleh satu user (bendahara/petugas).
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // ==================== Scopes ====================

    /**
     * Scope: Filter tagihan milik user tertentu.
     */
    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope: Filter tagihan yang belum dibayar.
     */
    public function scopeUnpaid(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_UNPAID);
    }

    /**
     * Scope: Filter tagihan yang sudah dibayar.
     */
    public function scopePaid(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PAID);
    }

    /**
     * Scope: Filter tagihan yang sudah jatuh tempo.
     */
    public function scopeOverdue(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_UNPAID)
            ->where('due_date', '<', now());
    }

    /**
<<<<<<< Updated upstream
=======
     * Tunggakan PBI-21: belum lunas dan melewati tanggal jatuh tempo di Jakarta.
     * Membaca daftar ini tidak mengubah status tagihan atau pembayaran.
     */
    public function scopeInArrears(Builder $query, ?string $asOf = null): Builder
    {
        return $query->whereIn('water_bills.status', [self::STATUS_UNPAID, 'overdue'])
            ->where('water_bills.due_date', '<', $asOf ?? today('Asia/Jakarta')->toDateString());
    }

    /**
>>>>>>> Stashed changes
     * Scope: Filter tagihan berdasarkan tahun.
     */
    public function scopeByYear(Builder $query, int $year): Builder
    {
        return $query->where('year', $year);
    }

    /**
     * Scope: Filter tagihan berdasarkan periode.
     */
    public function scopeByPeriod(Builder $query, string $period): Builder
    {
        return $query->where('billing_period', $period);
    }

    // ==================== Domain Helpers ====================

    public function isUnpaid(): bool
    {
        return $this->status === self::STATUS_UNPAID;
    }

    public function payableAmount(int $adminFee = 0): float
    {
        return (float) $this->total_amount + $adminFee;
    }

    // ==================== Accessors ====================

    /**
     * Accessor: Format total tagihan ke format Rupiah.
     */
    public function getFormattedAmountAttribute(): string
    {
        return 'Rp ' . number_format((float) $this->total_amount, 0, ',', '.');
    }

    /**
     * Accessor: Cek apakah tagihan sudah melewati jatuh tempo.
     */
    public function getIsOverdueAttribute(): bool
    {
        return $this->isUnpaid() && $this->due_date && $this->due_date->isPast();
    }
}
