<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Carbon\Carbon;

class Voucher extends Model
{
    protected $fillable = [
        'code',
        'type',
        'discount_type',
        'is_campaign',
        'amount',
        'total_quota',
        'used_count',
        'limit_per_user',
        'limit_per_device',
        'is_used',
        'used_by',
        'used_at',
        'order_id',
        'expires_at',
        'batch_label',
        'created_by',
        'category_id',
        'excluded_category_id',
        'reserved_for',
        'reserved_until',
    ];

    protected function casts(): array
    {
        return [
            'category_id'          => 'integer',
            'excluded_category_id' => 'integer',
            'amount'               => 'integer',
            'total_quota'          => 'integer',
            'used_count'           => 'integer',
            'limit_per_user'       => 'integer',
            'limit_per_device'     => 'integer',
            'is_campaign'          => 'boolean',
            'is_used'              => 'boolean',
            'used_at'              => 'datetime',
            'expires_at'           => 'datetime',
            'reserved_until'       => 'datetime',
        ];
    }

    // ─── Relationships ──────────────────────────────────────────────────────

    public function usages(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(VoucherUsage::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function excludedCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'excluded_category_id');
    }

    public function usedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'used_by');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reservedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reserved_for');
    }

    // ─── Scopes ─────────────────────────────────────────────────────────────

    /**
     * Voucher yang masih bisa dipakai (belum digunakan & belum kadaluarsa).
     */
    public function scopeAvailable($query)
    {
        return $query->where('is_used', false)
            ->where(function ($q) {
                $q->whereNull('expires_at')
                  ->orWhere('expires_at', '>=', now());
            });
    }

    /**
     * Voucher tersedia untuk game: belum digunakan, tidak kadaluarsa,
     * dan belum direservasi (atau reservasinya sudah expired).
     */
    public function scopeAvailableForGame($query, int $amount)
    {
        return $query->where('is_used', false)
            ->where('amount', $amount)
            ->whereNull('used_by')
            ->where(function ($q) {
                $q->whereNull('expires_at')
                  ->orWhere('expires_at', '>=', now());
            })
            ->where(function ($q) {
                // Belum direservasi, ATAU reservasinya sudah kedaluwarsa
                $q->whereNull('reserved_for')
                  ->orWhere('reserved_until', '<', now());
            });
    }

    public function scopeUsed($query)
    {
        return $query->where('is_used', true);
    }

    public function scopeExpired($query)
    {
        return $query->where('is_used', false)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now());
    }

    // ─── Accessors ──────────────────────────────────────────────────────────

    public function getFormattedAmountAttribute(): string
    {
        return 'Rp ' . number_format($this->amount, 0, ',', '.');
    }

    public function getIsExpiredAttribute(): bool
    {
        return $this->expires_at && $this->expires_at->isPast();
    }

    public function isPromo(): bool
    {
        return ($this->type ?? 'single') === 'promo';
    }

    public function isFreeShipping(): bool
    {
        return ($this->discount_type ?? 'fixed') === 'shipping';
    }

    public function hasUnlimitedPerUser(): bool
    {
        return $this->limit_per_user === null || (int) $this->limit_per_user <= 0;
    }

    public function hasUnlimitedPerDevice(): bool
    {
        return $this->limit_per_device === null || (int) $this->limit_per_device <= 0;
    }

    public function getStatusLabelAttribute(): string
    {
        if ($this->isPromo()) {
            if ($this->is_expired) {
                return 'Kadaluarsa';
            }
            if ($this->total_quota !== null && $this->used_count >= $this->total_quota) {
                return 'Kuota Habis';
            }
            return 'Promo Aktif';
        }

        if ($this->is_used) {
            return 'Terpakai';
        }
        if ($this->is_expired) {
            return 'Kadaluarsa';
        }
        return 'Tersedia';
    }

    // ─── Helpers ────────────────────────────────────────────────────────────

    /**
     * Validasi apakah voucher ini bisa digunakan oleh user dan device tertentu.
     */
    public function validateForUsage(?int $userId, ?string $deviceId): array
    {
        if ($this->is_expired) {
            return [
                'valid'   => false,
                'message' => 'Kode voucher sudah kadaluarsa pada ' . $this->expires_at->format('d/m/Y H:i') . '.',
            ];
        }

        if ($this->isPromo()) {
            if ($this->total_quota !== null && $this->used_count >= $this->total_quota) {
                return [
                    'valid'   => false,
                    'message' => 'Kuota voucher ' . $this->code . ' sudah habis.',
                ];
            }

            if ($userId && ! $this->hasUnlimitedPerUser()) {
                $userUsageCount = $this->usages()->where('user_id', $userId)->count();
                $maxUser = (int) $this->limit_per_user;
                if ($userUsageCount >= $maxUser) {
                    return [
                        'valid'   => false,
                        'message' => "Akun Anda sudah pernah menggunakan voucher {$this->code} (maksimal {$maxUser}x per akun).",
                    ];
                }
            }

            if (! empty($deviceId) && ! $this->hasUnlimitedPerDevice()) {
                $deviceUsageCount = $this->usages()->where('device_id', $deviceId)->count();
                $maxDevice = (int) $this->limit_per_device;
                if ($deviceUsageCount >= $maxDevice) {
                    return [
                        'valid'   => false,
                        'message' => "Perangkat ini sudah pernah menggunakan voucher {$this->code} (maksimal {$maxDevice}x per perangkat).",
                    ];
                }
            }

            return ['valid' => true, 'message' => 'Voucher valid.'];
        }

        if ($this->is_used) {
            return [
                'valid'   => false,
                'message' => 'Kode voucher sudah pernah digunakan.',
            ];
        }

        return ['valid' => true, 'message' => 'Voucher valid.'];
    }

    /**
     * Catat pemakaian voucher promo.
     */
    public function recordPromoUsage(
        int $userId,
        int $orderId,
        ?string $deviceId,
        ?string $deviceLabel,
        ?string $ipAddress,
        ?string $userAgent,
        int $discountAmount,
        ?string $trafficSource = null,
        ?string $trafficLabel = null,
        ?string $trafficCampaign = null
    ): VoucherUsage {
        $usage = $this->usages()->create([
            'user_id'          => $userId,
            'order_id'         => $orderId,
            'device_id'        => $deviceId ?: 'unknown',
            'device_label'     => $deviceLabel,
            'ip_address'       => $ipAddress,
            'user_agent'       => $userAgent,
            'traffic_source'   => $trafficSource,
            'traffic_label'    => $trafficLabel,
            'traffic_campaign' => $trafficCampaign,
            'discount_amount'  => $discountAmount,
        ]);

        $this->increment('used_count');

        return $usage;
    }

    /**
     * Generate kode voucher unik 4 karakter (huruf besar + angka).
     */
    public static function generateUniqueCode(int $length = 4): string
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // tanpa I, O, 0, 1 (menghindari ambigu)

        do {
            $code = '';
            for ($i = 0; $i < $length; $i++) {
                $code .= $chars[random_int(0, strlen($chars) - 1)];
            }
        } while (static::where('code', $code)->exists());

        return $code;
    }

    /**
     * Tandai voucher sebagai terpakai.
     */
    public function markAsUsed(int $userId, int $orderId): void
    {
        $this->update([
            'is_used'        => true,
            'used_by'        => $userId,
            'used_at'        => now(),
            'order_id'       => $orderId,
            'reserved_for'   => null,
            'reserved_until' => null,
        ]);
    }

    /**
     * Reservasi sementara voucher untuk pemain (5 menit).
     */
    public function reserveFor(int $userId): void
    {
        $this->update([
            'reserved_for'   => $userId,
            'reserved_until' => now()->addMinutes(5),
        ]);
    }

    /**
     * Lepaskan reservasi (voucher hangus / tidak diklaim).
     */
    public function releaseReservation(): void
    {
        $this->update([
            'reserved_for'   => null,
            'reserved_until' => null,
        ]);
    }

    /**
     * Klaim permanen voucher untuk user (setelah klik Simpan di game).
     * Voucher dipegang user tapi belum `is_used` (belum dipakai checkout).
     */
    public function claimByUser(int $userId): void
    {
        $this->update([
            'used_by'        => $userId,
            'reserved_for'   => null,
            'reserved_until' => null,
        ]);
    }

    /**
     * Ambil 1 voucher kampanye promo aktif untuk ditampilkan di katalog & halaman produk.
     */
    public static function activeCampaign(): ?self
    {
        $query = static::with(['category', 'excludedCategory'])
            ->where('type', 'promo')
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>=', now());
            })
            ->where(function ($q) {
                $q->whereNull('total_quota')->orWhereColumn('used_count', '<', 'total_quota');
            });

        if (\Illuminate\Support\Facades\Schema::hasColumn('vouchers', 'is_campaign')) {
            $query->where('is_campaign', true);
        } elseif (\Illuminate\Support\Facades\Schema::hasColumn('vouchers', 'discount_type')) {
            $query->where('discount_type', 'shipping');
        }

        return $query->orderByDesc('id')->first();
    }

    /**
     * Apakah voucher ini berlaku untuk produk tertentu (berdasarkan aturan kategori).
     */
    public function appliesToProduct(Product $product): bool
    {
        if ($this->excluded_category_id && (int) $product->category_id === (int) $this->excluded_category_id) {
            return false;
        }

        if ($this->category_id && (int) $product->category_id !== (int) $this->category_id) {
            return false;
        }

        return true;
    }
}
