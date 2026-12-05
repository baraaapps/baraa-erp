<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends Model
{
    protected $fillable = ['code', 'name', 'type', 'parent_code', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public const TYPES = [
        'asset' => 'أصول',
        'liability' => 'التزامات',
        'equity' => 'حقوق الملكية',
        'revenue' => 'إيرادات',
        'expense' => 'مصروفات',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function scopeByType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    /**
     * Account balance.
     * asset / expense  => sum(debit - credit)
     * liability / equity / revenue => sum(credit - debit)
     */
    public function balance(): float
    {
        $debit = (float) $this->lines()->sum('debit');
        $credit = (float) $this->lines()->sum('credit');

        return round(in_array($this->type, ['asset', 'expense'], true)
            ? $debit - $credit
            : $credit - $debit, 2);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
