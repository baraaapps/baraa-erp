<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
        'net',
        'status',
    ];

    protected $casts = [
        'basic_salary' => 'decimal:2',
        'allowances' => 'decimal:2',
        'gross' => 'decimal:2',
        'gosi_employee' => 'decimal:2',
        'gosi_employer' => 'decimal:2',
        'net' => 'decimal:2',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
