<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EndOfServiceSettlement extends Model
{
    use Auditable;

    protected $fillable = [
        'employee_id',
        'settlement_date',
        'service_days',
        'service_years',
        'last_wage',
        'amount',
        'journal_entry_id',
        'payroll_id',
        'notes',
    ];

    protected $casts = [
        'settlement_date' => 'date:Y-m-d',
        'service_years' => 'decimal:4',
        'last_wage' => 'decimal:2',
        'amount' => 'decimal:2',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function payroll(): BelongsTo
    {
        return $this->belongsTo(Payroll::class);
    }
}
