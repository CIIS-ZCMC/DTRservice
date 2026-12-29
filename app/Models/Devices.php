<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Devices extends Model
{
    protected $table = "devices";
    
    protected $fillable = [
        'device_name',
        'device_id',
        'serial_number',
        'ip_address',
        'com_key',
        'soap_port',
        'udp_port',
        'is_active',
        'is_registration',
        'for_attendance',
        'is_hrbliz',
        'receiver_by_default',
        'fp_version',
        'last_seen_at',
        'last_cleared_at',
    ];

    /**
     * Get the device's fingerprint algorithm version ('v10' or 'v9').
     */
    public function getFingerprintAlgorithm(): string
    {
        $val = trim((string)($this->fp_version ?? ''));
        if ($val === '9' || $val === '9.0' || $val === 'v9') {
            return 'v9';
        }
        if ($val === '10' || $val === '10.0' || $val === 'v10') {
            return 'v10';
        }

        // Check persistent cache fallback
        if (!empty($this->serial_number)) {
            $cached = cache()->get("device_algo_{$this->serial_number}");
            if ($cached === 'v9' || $cached === 'v10') {
                return $cached;
            }
        }

        return 'v10';
    }
    
    protected $casts = [
        'last_seen_at' => 'datetime',
        'last_cleared_at' => 'datetime',
        'is_active' => 'boolean',
        'is_registration' => 'boolean',
        'for_attendance' => 'boolean',
        'is_hrbliz' => 'boolean',
    ];

    protected static function booted()
    {
        static::creating(function ($device) {
            if ($device->is_hrbliz && !isset($device->attributes['receiver_by_default'])) {
                $device->attributes['receiver_by_default'] = 0;
            }
        });
    }

    /**
     * Accessor for receiver_by_default attribute.
     */
    public function getReceiverByDefaultAttribute($value): bool
    {
        return $this->canReceiveSync();
    }

    /**
     * Mutator for receiver_by_default attribute.
     */
    public function setReceiverByDefaultAttribute($value): void
    {
        $this->attributes['receiver_by_default'] = $value === null ? null : (bool)$value;
    }

    /**
     * Check if device is currently online (seen in the last 2 minutes)
     */
    public function isOnline(): bool
    {
        return $this->last_seen_at && $this->last_seen_at->diffInMinutes(now()) <= 2;
    }

    /**
     * Check if device requires an attendance log clear (e.g. not cleared in 7+ days)
     */
    public function needsLogClear(int $days = 7): bool
    {
        if (!$this->last_cleared_at) {
            return true;
        }

        return $this->last_cleared_at->diffInDays(now()) >= $days;
    }

    /**
     * Scope for active devices
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', 1);
    }

    /**
     * Scope for active devices that need log clearance
     */
    public function scopeNeedingLogClear($query, int $days = 7)
    {
        $cutoff = now()->subDays($days);
        return $query->where('is_active', 1)
            ->where(function ($q) use ($cutoff) {
                $q->whereNull('last_cleared_at')
                    ->orWhere('last_cleared_at', '<=', $cutoff);
            });
    }

    /**
     * Scope for HRBLIZ devices
     */
    public function scopeHrbliz($query)
    {
        return $query->where('is_hrbliz', 1);
    }

    /**
     * Scope for standard non-HRBLIZ devices
     */
     public function scopeStandard($query)
     {
         return $query->where(function ($q) {
             $q->whereNull('is_hrbliz')->orWhere('is_hrbliz', 0);
         });
     }

    /**
     * Determine whether this terminal is configured as an HRBLIZ terminal.
     * Strictly governed by the `is_hrbliz` column:
     *   - is_hrbliz = 1 -> HRBLIZ terminal (strictly syncs with hrbliz_biometric_id only)
     *   - is_hrbliz = 0 -> Standard terminal (syncs with default biometric_id)
     */
    public function isHrblizTerminal(): bool
    {
        return (bool) ($this->is_hrbliz ?? false);
    }

    /**
     * Resolve the exact PIN to use when syncing/pushing a biometric record to this device.
     *   - is_hrbliz = 1 -> returns hrbliz_biometric_id, or null (skip) if user has no hrbliz_biometric_id
     *   - is_hrbliz = 0 -> returns default biometric_id (or $fallbackPin)
     */
    public function resolveSyncPinFor(?\App\Models\Biometrics $bio, int|string|null $fallbackPin = null): ?int
    {
        if ($this->isHrblizTerminal()) {
            $hrblizPin = $bio?->hrbliz_biometric_id;
            return !empty($hrblizPin) && (int) $hrblizPin > 0 ? (int) $hrblizPin : null;
        }

        if ($bio && !empty($bio->biometric_id) && (int) $bio->biometric_id > 0) {
            return (int) $bio->biometric_id;
        }

        return ($fallbackPin !== null && (int) $fallbackPin > 0) ? (int) $fallbackPin : null;
    }

    /**
     * Check if this device is eligible to receive biometric sync updates.
     * HRBLIZ terminals (is_hrbliz = 1) can only receive sync if receiver_by_default is set to 1.
     * If is_hrbliz = 1 and receiver_by_default = 0, it is strictly skipped (send-only attendance mode).
     * Standard terminals (is_hrbliz = 0) receive sync unless receiver_by_default is explicitly 0.
     */
    public function canReceiveSync(): bool
    {
        $raw = $this->attributes['receiver_by_default'] ?? null;
        $isReceiver = ($raw !== false && $raw !== 0 && $raw !== '0' && $raw !== null);

        if ($this->isHrblizTerminal()) {
            return $isReceiver;
        }

        return $raw !== false && $raw !== 0 && $raw !== '0';
    }

    /**
     * Scope for devices eligible to receive biometric sync updates.
     * Includes standard non-HRBLIZ devices (receiver_by_default != 0)
     * AND HRBLIZ devices where receiver_by_default is explicitly 1.
     */
    public function scopeCanReceiveSync($query)
    {
        return $query->where(function ($q) {
            $q->where(function ($std) {
                $std->where(function ($h) {
                    $h->whereNull('is_hrbliz')->orWhere('is_hrbliz', 0);
                })->where(function ($r) {
                    $r->whereNull('receiver_by_default')->orWhere('receiver_by_default', 1);
                });
            })->orWhere(function ($hrb) {
                $hrb->where('is_hrbliz', 1)
                    ->where('receiver_by_default', 1);
            });
        });
    }
}

