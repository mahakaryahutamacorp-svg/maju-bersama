<?php

namespace App\Models;

use App\Traits\HasBranchScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class TaxAdjustment extends Model
{
    use HasBranchScope;
    use SoftDeletes;

    public const INCREASE = 'increase';

    public const DECREASE = 'decrease';

    public const EFFECT_TURNOVER = 'omzet';

    public const EFFECT_DPP = 'dpp';

    public const EFFECT_PPN = 'ppn';

    protected $fillable = [
        'tax_period_id',
        'branch_id',
        'direction',
        'amount',
        'effect',
        'reason',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
        ];
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(TaxPeriod::class, 'tax_period_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function signedAmount(): string
    {
        $amount = (string) $this->amount;

        return $this->direction === self::DECREASE ? '-'.$amount : $amount;
    }

    public function effectLabel(): string
    {
        return match ($this->effect) {
            self::EFFECT_DPP => 'DPP',
            self::EFFECT_PPN => 'PPN',
            default => 'Omzet',
        };
    }
}
