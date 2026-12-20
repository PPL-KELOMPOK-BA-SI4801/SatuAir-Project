<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use App\Models\Concerns\DefinesAttributeConfiguration;

class Payment extends Model
{
    use HasFactory, DefinesAttributeConfiguration;

    protected static function attributeConfigurationKey(): string
    {
        return 'model_attributes.payment';
    }

    // ==================== Boot ====================

    /**
     * Boot model: Generate reference_number otomatis saat membuat pembayaran baru.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (Payment $payment) {
            if (empty($payment->reference_number)) {
                $payment->reference_number = 'PAY-' . date('Ymd') . '-' . strtoupper(Str::random(6));
            }
        });
    }

    // ==================== Relationships ====================

    /**
     * Relasi: Pembayaran terkait dengan satu tagihan air.
     */
    public function waterBill(): BelongsTo
    {
        return $this->belongsTo(WaterBill::class);
    }

    /**
     * Relasi: Pembayaran dilakukan oleh satu user.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Relasi: Pembayaran diverifikasi oleh satu user (bendahara/petugas).
     */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    // ==================== Scopes ====================

    /**
     * Scope: Filter pembayaran yang menunggu verifikasi.
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope: Filter pembayaran yang sudah diverifikasi.
     */
    public function scopeVerified(Builder $query): Builder
    {
        return $query->where('status', 'verified');
    }
}

