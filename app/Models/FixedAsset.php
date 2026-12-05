<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * أصل ثابت (v1.4).
 *
 * يُسجَّل عند الشراء بقيد (مدين حساب الأصل / دائن نقدية أو بنك)،
 * ويُهلك شهريًا بالقسط الثابت حتى نهاية عمره الإنتاجي أو استبعاده.
 */
class FixedAsset extends Model
{
    use Auditable;

    protected $fillable = [
        'name', 'category', 'purchase_date', 'purchase_cost',
        'useful_life_months', 'residual_value', 'location',
        'status', 'account_code', 'disposed_at', 'disposal_price',
    ];

    protected $casts = [
        'purchase_date' => 'date',
        'purchase_cost' => 'decimal:2',
        'residual_value' => 'decimal:2',
        'disposal_price' => 'decimal:2',
        'disposed_at' => 'date',
    ];

    public const CATEGORIES = [
        'vehicles' => 'مركبات',
        'equipment' => 'معدات',
        'furniture' => 'أثاث ومفروشات',
        'computers' => 'أجهزة حاسوب',
        'other' => 'أخرى',
    ];

    /** حساب الأصل الثابت في دليل الحسابات حسب الفئة. */
    public const CATEGORY_ACCOUNTS = [
        'vehicles' => '1051',
        'equipment' => '1050',
        'furniture' => '1053',
        'computers' => '1052',
        'other' => '1050',
    ];

    public const STATUSES = [
        'in_use' => 'قيد الاستخدام',
        'disposed' => 'مستبعد',
    ];

    /** حساب مجمع الإهلاك (حساب أصول مقابل — رصيده دائن). */
    public const ACCUMULATED_ACCOUNT = '1059';

    /** حساب مصروف الإهلاك الشهري. */
    public const EXPENSE_ACCOUNT = '5050';

    public function depreciations(): HasMany
    {
        return $this->hasMany(AssetDepreciation::class)->orderBy('month');
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function isDisposed(): bool
    {
        return $this->status === 'disposed';
    }

    /** القاعدة القابلة للإهلاك = التكلفة − القيمة المتبقية. */
    public function depreciableBase(): float
    {
        return round((float) $this->purchase_cost - (float) $this->residual_value, 2);
    }

    /** القسط الشهري الثابت = (التكلفة − المتبقية) ÷ العمر بالأشهر. */
    public function monthlyAmount(): float
    {
        if ($this->useful_life_months <= 0) {
            return 0.0;
        }

        return round($this->depreciableBase() / $this->useful_life_months, 2);
    }

    /** مجمع الإهلاك المرحّل حتى الآن. */
    public function accumulatedDepreciation(): float
    {
        return round((float) $this->depreciations()->sum('amount'), 2);
    }

    /** القيمة الدفترية = التكلفة − مجمع الإهلاك. */
    public function bookValue(): float
    {
        return round((float) $this->purchase_cost - $this->accumulatedDepreciation(), 2);
    }

    /** أول شهر إهلاك (شهر الشراء بصيغة YYYY-MM). */
    public function firstMonth(): string
    {
        return Carbon::parse($this->purchase_date)->format('Y-m');
    }

    /** آخر شهر إهلاك (شهر الشراء + العمر − شهر واحد). */
    public function lastMonth(): string
    {
        return Carbon::parse($this->purchase_date)
            ->addMonths($this->useful_life_months - 1)
            ->format('Y-m');
    }

    /** هل ما زال الأصل داخل عمره الإنتاجي في هذا الشهر؟ */
    public function isDepreciableIn(string $month): bool
    {
        return $month >= $this->firstMonth() && $month <= $this->lastMonth();
    }
}
