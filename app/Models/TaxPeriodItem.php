<?php

namespace App\Models;

use App\Traits\HasBranchScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class TaxPeriodItem extends Model
{
    use HasBranchScope;
    use SoftDeletes;

    public const SOURCE_SALE = 'sale';

    public const SOURCE_RETURN = 'sales_return';

    public const SOURCE_MANUAL = 'manual';

    public const ROLE_INCOME = 'income';

    public const ROLE_RETURN = 'return';

    public const INCLUDED = 'included';

    public const EXCLUDED = 'excluded';

    protected $fillable = [
        'tax_period_id',
        'branch_id',
        'source_type',
        'source_id',
        'line_role',
        'document_number',
        'document_date',
        'customer_name',
        'description',
        'original_gross',
        'original_discount',
        'original_net',
        'original_dpp',
        'original_tax',
        'original_exempt',
        'adjusted_gross',
        'adjusted_discount',
        'adjusted_net',
        'adjusted_dpp',
        'adjusted_tax',
        'adjusted_exempt',
        'pending_gross',
        'pending_discount',
        'pending_net',
        'pending_dpp',
        'pending_tax',
        'pending_exempt',
        'inclusion_status',
        'exclusion_reason',
        'adjustment_reason',
        'is_user_touched',
        'sync_status',
    ];

    protected function casts(): array
    {
        return [
            'document_date' => 'date',
            'original_gross' => 'decimal:2',
            'original_discount' => 'decimal:2',
            'original_net' => 'decimal:2',
            'original_dpp' => 'decimal:2',
            'original_tax' => 'decimal:2',
            'original_exempt' => 'decimal:2',
            'adjusted_gross' => 'decimal:2',
            'adjusted_discount' => 'decimal:2',
            'adjusted_net' => 'decimal:2',
            'adjusted_dpp' => 'decimal:2',
            'adjusted_tax' => 'decimal:2',
            'adjusted_exempt' => 'decimal:2',
            'pending_gross' => 'decimal:2',
            'pending_discount' => 'decimal:2',
            'pending_net' => 'decimal:2',
            'pending_dpp' => 'decimal:2',
            'pending_tax' => 'decimal:2',
            'pending_exempt' => 'decimal:2',
            'is_user_touched' => 'boolean',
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

    public function isManual(): bool
    {
        return $this->source_type === self::SOURCE_MANUAL;
    }

    public function isReturn(): bool
    {
        return $this->line_role === self::ROLE_RETURN;
    }

    public function isIncluded(): bool
    {
        return $this->inclusion_status === self::INCLUDED;
    }

    public function sourceLabel(): string
    {
        return match ($this->source_type) {
            self::SOURCE_RETURN => 'Retur kasir',
            self::SOURCE_MANUAL => 'Catatan manual',
            default => 'Penjualan kasir',
        };
    }
}
