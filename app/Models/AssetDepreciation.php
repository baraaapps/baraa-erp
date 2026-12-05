<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * سطر إهلاك شهري واحد لأصل ثابت (v1.4).
 * قيد (fixed_asset_id, month) فريد — يمنع ترحيل الشهر نفسه مرتين.
 */
class AssetDepreciation extends Model
{
    protected $fillable = ['fixed_asset_id', 'month', 'amount', 'journal_entry_id'];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(FixedAsset::class, 'fixed_asset_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
