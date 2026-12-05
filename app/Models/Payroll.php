<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Payroll extends Model
{
    use Auditable;
    protected $fillable = [
        'employee_id',
        'month',
        'basic_salary',
        'allowances',
        'gross',
        'gosi_employee',
        'gosi_employer',
        'advance_repayment',
        'deductions_total',
        'eosb_amount',
        'net',
        'status',
    ];

    protected $casts = [
        'basic_salary' => 'decimal:2',
        'allowances' => 'decimal:2',
        'gross' => 'decimal:2',
        'gosi_employee' => 'decimal:2',
        'gosi_employer' => 'decimal:2',
        'advance_repayment' => 'decimal:2',
        'deductions_total' => 'decimal:2',
        'eosb_amount' => 'decimal:2',
        'net' => 'decimal:2',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function advanceRepayments(): HasMany
    {
        return $this->hasMany(PayrollAdvanceRepayment::class);
    }

    public function deductionItems(): HasMany
    {
        return $this->hasMany(PayrollDeductionItem::class);
    }

    public function eosbSettlement(): HasOne
    {
        return $this->hasOne(EndOfServiceSettlement::class);
    }
}
