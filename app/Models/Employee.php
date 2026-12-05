<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Employee extends Model
{
    use Auditable;
    protected $fillable = [
        'employee_no',
        'name',
        'nationality',
        'department_id',
        'job_title',
        'basic_salary',
        'allowances',
        'hire_date',
        'is_active',
    ];

    protected $casts = [
        'basic_salary' => 'decimal:2',
        'allowances' => 'decimal:2',
        'hire_date' => 'date:Y-m-d',
        'is_active' => 'boolean',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function leaves(): HasMany
    {
        return $this->hasMany(Leave::class);
    }

    public function payrolls(): HasMany
    {
        return $this->hasMany(Payroll::class);
    }

    public function grossSalary(): float
    {
        return round((float) $this->basic_salary + (float) $this->allowances, 2);
    }

    public function isSaudi(): bool
    {
        return $this->nationality === 'saudi';
    }
}
