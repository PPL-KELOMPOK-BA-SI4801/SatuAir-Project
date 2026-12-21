<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'role',
        'address',
        'customer_id',
        'avatar',
        'status',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => 'string',
        ];
    }

    // ==================== Relationships ====================

    /**
     * Relasi: User memiliki banyak meter air.
     */
    public function waterMeters(): HasMany
    {
        return $this->hasMany(WaterMeter::class);
    }

    /**
     * Relasi: User memiliki banyak tagihan air.
     */
    public function waterBills(): HasMany
    {
        return $this->hasMany(WaterBill::class);
    }

    public function groupHistories(): HasMany
    {
        return $this->hasMany(CustomerGroupHistory::class)->orderByDesc('effective_period');
    }

    public function groupForPeriod(\Carbon\Carbon $period): ?TariffCategory
    {
        $history = $this->groupHistories()->whereDate('effective_period', '<=', $period->copy()->startOfMonth())->orderByDesc('effective_period')->first();
        if ($history) return $history->newGroup;
        return $this->tariffCategory()->first();
    }

    public function tariffCategory(): BelongsTo
    {
        return $this->belongsTo(TariffCategory::class, 'tariff_category_id');
    }

    /**
     * Relasi: User memiliki banyak pembayaran.
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Relasi: User memiliki banyak pengaduan.
     */
    public function complaints(): HasMany
    {
        return $this->hasMany(Complaint::class);
    }

    public function roleModel(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role', 'name');
    }

    public function hasPermission(string $permission): bool
    {
        return $this->roleModel()->whereHas('permissions', fn (Builder $query) => $query->where('name', $permission))->exists();
    }

    // ==================== Helper Methods ====================

    /**
     * Cek apakah user adalah Bendahara.
     */
    public function isBendahara(): bool
    {
        return $this->role === 'bendahara';
    }

    /**
     * Cek apakah user adalah Petugas.
     */
    public function isPetugas(): bool
    {
        return $this->role === 'petugas';
    }

    /**
     * Cek apakah user adalah Masyarakat.
     */
    public function isMasyarakat(): bool
    {
        return $this->role === 'masyarakat';
    }

    // ==================== Scopes ====================

    /**
     * Scope: Filter user berdasarkan role.
     */
    public function scopeByRole(Builder $query, string $role): Builder
    {
        return $query->where('role', $role);
    }
}
