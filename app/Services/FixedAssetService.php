<?php

namespace App\Services;

use App\Models\FixedAsset;
use App\Models\JournalEntry;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * خدمة الأصول الثابتة والإهلاك (v1.4).
 *
 * - الشراء: قيد مدين حساب الأصل (1050–1053 حسب الفئة) / دائن نقدية 1010
 *   أو بنك 1020 حسب طريقة الدفع.
 * - الإهلاك الشهري (قسط ثابت): (التكلفة − القيمة المتبقية) ÷ العمر بالأشهر.
 *   شهر الإهلاك الأخير يأخذ باقي القاعدة القابلة للإهلاك حتى لا يبقى
 *   فرق هللات من التقريب. قيد واحد لكل تشغيل شهري: مدين مصروف إهلاك
 *   5050 (سطر لكل أصل) / دائن مجمع الإهلاك 1059. التشغيل مُكرَّر آمن:
 *   صف إهلاك واحد لكل (أصل، شهر) بقيد فريد، فإعادة التشغيل لنفس الشهر
 *   لا ترحّل شيئًا.
 * - الاستبعاد: يزيل التكلفة ومجمع الإهلاك، ويعترف بالربح (دائن 4020
 *   إيرادات أخرى) أو الخسارة (مدين 5040 مصروفات تشغيلية) مقابل سعر البيع.
 */
class FixedAssetService
{
    public function __construct(protected JournalService $journals)
    {
    }

    /**
     * تسجيل أصل جديد + قيد الشراء.
     *
     * @param  array{name: string, category: string, purchase_date: string, purchase_cost: float, useful_life_months: int, residual_value?: float, location?: ?string, payment_method?: string}  $data
     */
    public function createAsset(array $data): FixedAsset
    {
        $category = $data['category'] ?? 'equipment';
        $cost = round((float) ($data['purchase_cost'] ?? 0), 2);
        $life = (int) ($data['useful_life_months'] ?? 0);
        $residual = round((float) ($data['residual_value'] ?? 0), 2);
        $paymentMethod = $data['payment_method'] ?? 'cash';

        if ($cost <= 0) {
            throw new InvalidArgumentException('تكلفة الشراء يجب أن تكون أكبر من صفر.');
        }
        if ($life < 1) {
            throw new InvalidArgumentException('العمر الإنتاجي يجب أن يكون شهرًا واحدًا على الأقل.');
        }
        if ($residual < 0 || $residual >= $cost) {
            throw new InvalidArgumentException('القيمة المتبقية يجب أن تكون بين صفر وتكلفة الشراء.');
        }
        if (! isset(FixedAsset::CATEGORIES[$category])) {
            throw new InvalidArgumentException("فئة الأصل غير معروفة: {$category}.");
        }
        if (! in_array($paymentMethod, ['cash', 'bank'], true)) {
            throw new InvalidArgumentException('طريقة الدفع يجب أن تكون نقدية أو بنك.');
        }

        $accountCode = FixedAsset::CATEGORY_ACCOUNTS[$category];

        return DB::transaction(function () use ($data, $category, $cost, $life, $residual, $paymentMethod, $accountCode) {
            $asset = FixedAsset::create([
                'name' => $data['name'],
                'category' => $category,
                'purchase_date' => $data['purchase_date'],
                'purchase_cost' => $cost,
                'useful_life_months' => $life,
                'residual_value' => $residual,
                'location' => $data['location'] ?? null,
                'status' => 'in_use',
                'account_code' => $accountCode,
            ]);

            $creditAccount = $paymentMethod === 'bank' ? '1020' : '1010';

            $this->journals->post(
                $data['purchase_date'],
                "شراء أصل ثابت — {$asset->name}",
                [
                    ['account_code' => $accountCode, 'debit' => $cost, 'credit' => 0, 'description' => $asset->name],
                    ['account_code' => $creditAccount, 'debit' => 0, 'credit' => $cost, 'description' => $asset->name],
                ],
                'fixed_asset',
                $asset->id
            );

            return $asset->fresh();
        });
    }

    /**
     * مبلغ إهلاك أصل واحد في شهر معيّن (YYYY-MM).
     * صفر إن كان الشهر خارج العمر الإنتاجي، أو كان الأصل مستبعدًا،
     * أو سبق ترحيل الشهر. آخر شهر يأخذ باقي القاعدة (تصحيح التقريب).
     */
    public function monthlyAmountFor(FixedAsset $asset, string $month): float
    {
        if ($asset->isDisposed() || ! $asset->isDepreciableIn($month)) {
            return 0.0;
        }

        if ($asset->depreciations()->where('month', $month)->exists()) {
            return 0.0;
        }

        $base = $asset->depreciableBase();
        $already = $asset->accumulatedDepreciation();
        $remaining = round($base - $already, 2);

        if ($remaining <= 0) {
            return 0.0;
        }

        // آخر شهر: باقي القاعدة بعد (العمر−1) قسطًا شهريًا — يصحّح هللات
        // التقريب حتى لو لم تُرحَّل بعض الأشهر السابقة بعد.
        if ($month === $asset->lastMonth()) {
            $priorSlices = round($asset->monthlyAmount() * ($asset->useful_life_months - 1), 2);

            return round($base - max($already, $priorSlices), 2);
        }

        return min($asset->monthlyAmount(), $remaining);
    }

    /**
     * ترحيل الإهلاك الشهري لكل الأصول النشطة في شهر معيّن.
     * يعيد القيد المرحَّل، أو null إن لم يكن هناك ما يُرحَّل
     * (كل الأصول مُهلكة لهذا الشهر أصلًا، أو لا أصول نشطة).
     */
    public function runMonthly(string $month): ?JournalEntry
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
            throw new InvalidArgumentException('الشهر يجب أن يكون بصيغة YYYY-MM.');
        }

        $lines = [];
        $toPost = [];
        $total = 0.0;

        foreach (FixedAsset::where('status', 'in_use')->orderBy('id')->get() as $asset) {
            $amount = $this->monthlyAmountFor($asset, $month);

            if ($amount <= 0) {
                continue;
            }

            $lines[] = [
                'account_code' => FixedAsset::EXPENSE_ACCOUNT,
                'debit' => $amount,
                'credit' => 0,
                'description' => "إهلاك شهري {$month} — {$asset->name}",
            ];
            $toPost[] = ['asset' => $asset, 'amount' => $amount];
            $total = round($total + $amount, 2);
        }

        if ($toPost === []) {
            return null;
        }

        $lines[] = [
            'account_code' => FixedAsset::ACCUMULATED_ACCOUNT,
            'debit' => 0,
            'credit' => $total,
            'description' => "مجمع إهلاك الأصول الثابتة — {$month}",
        ];

        $date = Carbon::createFromFormat('Y-m', $month)->endOfMonth()->format('Y-m-d');

        return DB::transaction(function () use ($month, $date, $lines, $toPost) {
            $entry = $this->journals->post(
                $date,
                "إهلاك شهري للأصول الثابتة — {$month}",
                $lines,
                'asset_depreciation',
                null
            );

            foreach ($toPost as $item) {
                $item['asset']->depreciations()->create([
                    'month' => $month,
                    'amount' => $item['amount'],
                    'journal_entry_id' => $entry->id,
                ]);
            }

            return $entry;
        });
    }

    /**
     * استبعاد أصل (بيع بسعر اختياري، أو شطب بسعر صفر).
     * يزيل التكلفة ومجمع الإهلاك، ويعترف بالربح/الخسارة.
     *
     * @throws InvalidArgumentException إن كان الأصل مستبعدًا أصلًا.
     */
    public function dispose(FixedAsset $asset, ?float $salePrice, string $date, string $paymentMethod = 'cash'): JournalEntry
    {
        if ($asset->isDisposed()) {
            throw new InvalidArgumentException('الأصل مستبعد أصلًا ولا يمكن استبعاده مرة أخرى.');
        }

        $sale = round($salePrice ?? 0, 2);
        if ($sale < 0) {
            throw new InvalidArgumentException('سعر البيع لا يمكن أن يكون سالبًا.');
        }

        $cost = round((float) $asset->purchase_cost, 2);
        $accumulated = $asset->accumulatedDepreciation();
        $book = round($cost - $accumulated, 2);
        $gain = round(max($sale - $book, 0), 2);
        $loss = round(max($book - $sale, 0), 2);
        $creditAccount = $paymentMethod === 'bank' ? '1020' : '1010';

        $lines = [];

        if ($accumulated > 0) {
            $lines[] = ['account_code' => FixedAsset::ACCUMULATED_ACCOUNT, 'debit' => $accumulated, 'credit' => 0, 'description' => "إزالة مجمع إهلاك — {$asset->name}"];
        }
        if ($sale > 0) {
            $lines[] = ['account_code' => $creditAccount, 'debit' => $sale, 'credit' => 0, 'description' => "مقابل بيع الأصل — {$asset->name}"];
        }
        if ($loss > 0) {
            $lines[] = ['account_code' => '5040', 'debit' => $loss, 'credit' => 0, 'description' => "خسارة استبعاد أصل — {$asset->name}"];
        }
        $lines[] = ['account_code' => $asset->account_code, 'debit' => 0, 'credit' => $cost, 'description' => "إزالة تكلفة الأصل — {$asset->name}"];
        if ($gain > 0) {
            $lines[] = ['account_code' => '4020', 'debit' => 0, 'credit' => $gain, 'description' => "ربح استبعاد أصل — {$asset->name}"];
        }

        return DB::transaction(function () use ($asset, $sale, $date, $lines) {
            $entry = $this->journals->post(
                $date,
                "استبعاد أصل ثابت — {$asset->name}",
                $lines,
                'asset_disposal',
                $asset->id
            );

            $asset->update([
                'status' => 'disposed',
                'disposed_at' => $date,
                'disposal_price' => $sale,
            ]);

            return $entry;
        });
    }

    /**
     * جدول الإهلاك المتوقع لأصل: كل شهر من شهر الشراء حتى نهاية العمر،
     * مع المبلغ المتوقع والسطر المرحَّل (إن وُجد) وحالته.
     *
     * @return array<int, array{month: string, expected: float, posted: ?\App\Models\AssetDepreciation, status: string}>
     */
    public function schedule(FixedAsset $asset): array
    {
        $posted = $asset->depreciations()->get()->keyBy('month');
        $schedule = [];
        $cursor = Carbon::parse($asset->purchase_date)->startOfMonth();
        $last = Carbon::parse($asset->purchase_date)->addMonths($asset->useful_life_months - 1)->startOfMonth();
        $accumulated = 0.0;

        while ($cursor <= $last) {
            $month = $cursor->format('Y-m');
            $row = $posted->get($month);

            if ($row) {
                $expected = (float) $row->amount;
                $accumulated = round($accumulated + $expected, 2);
            } else {
                // المبلغ المتوقع لهذا الشهر: القسط الثابت، وآخر شهر يأخذ
                // باقي القاعدة بعد الأقساط السابقة (تصحيح التقريب).
                $remaining = round($asset->depreciableBase() - $accumulated, 2);
                $expected = $month === $asset->lastMonth()
                    ? max($remaining, 0.0)
                    : min($asset->monthlyAmount(), max($remaining, 0.0));
                $accumulated = round($accumulated + $expected, 2);
            }

            $disposedMonth = $asset->disposed_at ? Carbon::parse($asset->disposed_at)->format('Y-m') : null;
            $status = $row ? 'posted' : ($asset->isDisposed() && $disposedMonth !== null && $month >= $disposedMonth ? 'stopped' : 'pending');

            $schedule[] = ['month' => $month, 'expected' => $expected, 'posted' => $row, 'status' => $status];
            $cursor->addMonth();
        }

        return $schedule;
    }
}
