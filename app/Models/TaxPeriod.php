<?php

namespace App\Models;

use App\Traits\HasBranchScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaxPeriod extends Model
{
    use HasBranchScope;

    public const LEGAL_NAME = 'CV. Maju Bersama';

    public const SCHEME_UMKM = 'pph_final_umkm';

    public const SCHEME_BOOKS = 'pembukuan';

    public const SCHEME_CUSTOM = 'custom';

    public const BASE_TURNOVER = 'omzet_bersih';

    public const BASE_DPP = 'dpp';

    public const PPN_NONE = 'none';

    public const PPN_STORED = 'stored';

    public const PPN_RECALCULATED = 'recalculated';

    protected $fillable = [
        'legal_name',
        'branch_id',
        'scope_key',
        'period_start',
        'period_end',
        'scheme',
        'base_mode',
        'pph_rate',
        'ppn_rate',
        'ppn_mode',
        'status',
        'payment_reference',
        'payment_note',
        'reported_note',
        'notes',
        'paid_at',
        'reported_at',
        'pulled_at',
        'pulled_by',
        'locked_at',
        'locked_by',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'pph_rate' => 'decimal:4',
            'ppn_rate' => 'decimal:4',
            'paid_at' => 'datetime',
            'reported_at' => 'datetime',
            'pulled_at' => 'datetime',
            'locked_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function locker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    public function puller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pulled_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(TaxPeriodItem::class);
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(TaxAdjustment::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(TaxAuditLog::class);
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    public function scopeLabel(): string
    {
        if ($this->branch_id === null) {
            return 'Gabungan Cabang';
        }

        return $this->branch?->name ?? 'Cabang';
    }

    public static function scopeKeyFor(?int $branchId): string
    {
        return $branchId === null ? 'all' : 'branch:'.$branchId;
    }

    public function schemeLabel(): string
    {
        return match ($this->scheme) {
            self::SCHEME_BOOKS => 'Pembukuan / simulasi DPP & PPN',
            self::SCHEME_CUSTOM => 'Kustom',
            default => 'PPh Final UMKM',
        };
    }

    public function baseLabel(): string
    {
        return $this->base_mode === self::BASE_DPP ? 'DPP efektif' : 'Omzet bersih';
    }

    public function ppnModeLabel(): string
    {
        return match ($this->ppn_mode) {
            self::PPN_STORED => 'PPN tercatat di kasir',
            self::PPN_RECALCULATED => 'PPN dihitung ulang dari DPP',
            default => 'PPN tidak dihitung',
        };
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'reviewed' => 'Sudah dicek',
            'ready' => 'Siap rekap',
            'paid' => 'Sudah disetor',
            'reported' => 'Sudah dilaporkan',
            default => 'Data ditarik',
        };
    }
}
