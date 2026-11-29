<?php

namespace App\Services\Tax;

use App\Models\TaxAuditLog;
use App\Models\TaxPeriod;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class TaxAuditLogger
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(
        TaxPeriod $period,
        User $actor,
        string $action,
        ?Model $subject = null,
        ?array $before = null,
        ?array $after = null,
    ): void {
        $branchId = $period->branch_id;
        if ($branchId === null && $subject !== null) {
            $subjectBranch = $subject->getAttribute('branch_id');
            $branchId = $subjectBranch !== null ? (int) $subjectBranch : null;
        }
        if ($branchId === null) {
            $branchId = $actor->branch_id;
        }

        TaxAuditLog::query()->create([
            'tax_period_id' => $period->id,
            'branch_id' => $branchId,
            'user_id' => $actor->id,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'before_json' => $before,
            'after_json' => $after,
        ]);
    }
}
