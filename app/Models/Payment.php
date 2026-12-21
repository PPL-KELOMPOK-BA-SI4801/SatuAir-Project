<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use App\Models\Concerns\DefinesAttributeConfiguration;

class Payment extends Model
{
    use HasFactory, DefinesAttributeConfiguration;

<<<<<<< Updated upstream
    protected static function attributeConfigurationKey(): string
=======
    public const STATUS_PENDING = 'pending';
    public const STATUS_VERIFIED = 'verified';
    public const STATUS_CANCELLED = 'cancelled';
    public const DEFAULT_VA_PREFIX = '1019 2000';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'water_bill_id',
        'user_id',
        'amount',
        'payment_method',
        'payment_proof',
        'transaction_id',
        'reference_number',
        'status',
        'verified_by',
        'verified_at',
        'notes',
        'paid_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
>>>>>>> Stashed changes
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
                $payment->reference_number = static::generateReferenceNumber();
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
        return $query->where('status', self::STATUS_PENDING);
    }

    /**
     * Scope: Filter pembayaran yang sudah diverifikasi.
     */
    public function scopeVerified(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_VERIFIED);
    }

    /**
     * Scope: Filter pembayaran milik user tertentu.
     */
    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope: Terapkan filter riwayat pembayaran masyarakat.
     */
    public function scopeFilterHistory(Builder $query, array $filters): Builder
    {
        return $query
            ->when(filled($filters['status'] ?? null), fn (Builder $q) => $q->where('status', $filters['status']))
            ->when(filled($filters['method'] ?? null), fn (Builder $q) => $q->where('payment_method', $filters['method']))
            ->when(filled($filters['year'] ?? null), fn (Builder $q) => $q->whereYear('created_at', $filters['year']));
    }

    // ==================== Domain Helpers ====================

    public static function generateReferenceNumber(): string
    {
        return 'PAY-' . date('Ymd') . '-' . strtoupper(Str::random(6));
    }

    public static function formatVaNumber(string $prefix, int $userId, int $billId): string
    {
        return $prefix . ' ' . str_pad((string) $userId, 4, '0', STR_PAD_LEFT) . ' ' . str_pad((string) $billId, 4, '0', STR_PAD_LEFT);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isAwaitingConfirmation(): bool
    {
        return $this->isPending() && $this->paid_at !== null;
    }

    public function isCancellable(): bool
    {
        return $this->isPending() && $this->paid_at === null;
    }

    public function isVirtualAccount(): bool
    {
        return str_starts_with((string) $this->payment_method, 'va_');
    }

    public function resolveVaNumber(): ?string
    {
        $vaNumber = null;

        if ($this->notes && str_contains($this->notes, 'va_number')) {
            $decoded = json_decode($this->notes, true);
            $vaNumber = $decoded['va_number'] ?? null;
        }

        if (! $vaNumber && $this->isVirtualAccount()) {
            return static::formatVaNumber(self::DEFAULT_VA_PREFIX, (int) $this->user_id, (int) $this->water_bill_id);
        }

        return $vaNumber;
    }

    public function markSubmitted(): void
    {
        $this->update(['paid_at' => now()]);
    }

    public function markCancelled(): void
    {
        $this->update(['status' => self::STATUS_CANCELLED]);
    }
}

