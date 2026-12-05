<?php

namespace App\Services;

use App\Models\Installment;
use App\Models\InstallmentPlan;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * خدمة التقسيط (v1.6).
 *
 * خطط التقسيط تُبنى على آلية دفع الفواتير الموجودة: إنشاء الخطة يسجّل
 * الدفعة الأولى (إن وُجدت) عبر InvoiceService::recordPayment()، وتحصيل
 * كل قسط يسجّل دفعة فاتورة عبرها أيضًا — فتبقى القيود ورصيد العميل
 * وحالة الفاتورة صحيحة دون تكرار أي منطق محاسبي هنا.
 */
class InstallmentService
{
    public const MIN_COUNT = 2;
    public const MAX_COUNT = 24;
    public const DUE_SOON_DAYS = 7;

    /**
     * قسمة مبلغ على عدد أقساط متساوية؛ فروقات التقريب (سنتات) تذهب
     * للقسط الأخير حتى يكون المجموع مساويًا للمبلغ بالضبط.
     *
     * @return float[] مبالغ الأقساط بالترتيب
     */
    public static function splitAmounts(float $total, int $count): array
    {
        $total = round($total, 2);
        $base = floor($total * 100 / $count) / 100;
        $base = round($base, 2);

        $amounts = array_fill(0, $count, $base);
        $amounts[$count - 1] = round($total - $base * ($count - 1), 2);

        return $amounts;
    }

    /**
     * إنشاء خطة تقسيط لفاتورة مصدرة: أقساط شهرية متساوية من أول تاريخ
     * استحقاق. الدفعة الأولى (اختيارية) تُسجَّل دفعة فورية على الفاتورة،
     * والأقساط تموّل الباقي.
     *
     * يرمي InvalidArgumentException إن: كانت الفاتورة مسودة أو مدفوعة
     * بالكامل، أو كان لها خطة نشطة، أو كان العدد خارج 2..24، أو كانت
     * الدفعة الأولى سالبة أو لا تترك مبلغًا يُقسَّط.
     */
    public function createPlan(Invoice $invoice, int $count, string $firstDueDate, float $downPayment = 0, ?string $notes = null): InstallmentPlan
    {
        $downPayment = round($downPayment, 2);

        if (! in_array($invoice->status, ['issued', 'partially_paid', 'overdue'], true)) {
            throw new InvalidArgumentException('لا يمكن تقسيط فاتورة بحالة «'.$invoice->status.'» — يجب أن تكون مصدرة أولاً.');
        }

        if ($invoice->installmentPlan()->where('status', 'active')->exists()) {
            throw new InvalidArgumentException('لهذه الفاتورة خطة تقسيط نشطة بالفعل.');
        }

        $remaining = $invoice->remaining();
        if ($remaining <= 0) {
            throw new InvalidArgumentException('لا يوجد مبلغ متبقٍّ على هذه الفاتورة لتقسيطه.');
        }

        if ($count < self::MIN_COUNT || $count > self::MAX_COUNT) {
            throw new InvalidArgumentException('عدد الأقساط يجب أن يكون بين '.self::MIN_COUNT.' و'.self::MAX_COUNT.'.');
        }

        if ($downPayment < 0 || $downPayment >= $remaining) {
            throw new InvalidArgumentException('الدفعة الأولى يجب أن تكون صفرًا أو أكثر، وأقل من المتبقي على الفاتورة ('.$remaining.' ر.س).');
        }

        $financed = round($remaining - $downPayment, 2);
        $amounts = self::splitAmounts($financed, $count);
        $firstDue = Carbon::parse($firstDueDate)->startOfDay();

        return DB::transaction(function () use ($invoice, $count, $downPayment, $financed, $amounts, $firstDue, $notes) {
            // الدفعة الأولى دفعة فاتورة عادية (قيد + رصيد عميل + حالة فاتورة).
            if ($downPayment > 0) {
                app(InvoiceService::class)->recordPayment($invoice->fresh(), $downPayment, 'cash', 'دفعة أولى — خطة تقسيط');
            }

            $plan = InstallmentPlan::create([
                'number' => $this->nextNumber(),
                'invoice_id' => $invoice->id,
                'customer_id' => $invoice->customer_id,
                'total_amount' => $financed,
                'down_payment' => $downPayment,
                'installments_count' => $count,
                'first_due_date' => $firstDue->format('Y-m-d'),
                'status' => 'active',
                'notes' => $notes,
            ]);

            foreach ($amounts as $i => $amount) {
                $plan->installments()->create([
                    'sequence' => $i + 1,
                    'due_date' => $firstDue->copy()->addMonthsNoOverflow($i)->format('Y-m-d'),
                    'amount' => $amount,
                    'status' => 'pending',
                ]);
            }

            return $plan->fresh(['installments']);
        });
    }

    /**
     * تحصيل قسط محدَّد: المبلغ يجب أن يساوي مبلغ القسط بالضبط (زيادة أو
     * نقصان مرفوضة)، والأقساط تُحصَّل بالترتيب (قسط سابق غير مدفوع يمنع
     * تحصيل اللاحق). التحصيل دفعة فاتورة عبر InvoiceService (قيد + رصيد
     * عميل + حالة فاتورة)، ثم يُعلَّم القسط مدفوعًا ويُربط بالدفعة.
     */
    public function collect(Installment $installment, float $amount, string $method, ?string $reference = null): InvoicePayment
    {
        $amount = round($amount, 2);
        $installment->loadMissing('plan.invoice');

        if ($installment->status === 'paid') {
            throw new InvalidArgumentException('هذا القسط مدفوع بالفعل.');
        }

        if ($installment->plan->status !== 'active') {
            throw new InvalidArgumentException('خطة التقسيط هذه ليست نشطة.');
        }

        if ($amount !== round((float) $installment->amount, 2)) {
            throw new InvalidArgumentException('مبلغ التحصيل يجب أن يساوي مبلغ القسط بالضبط ('.number_format((float) $installment->amount, 2).' ر.س) — لا زيادة ولا نقصان.');
        }

        $earlierUnpaid = Installment::where('installment_plan_id', $installment->installment_plan_id)
            ->where('sequence', '<', $installment->sequence)
            ->where('status', 'pending')
            ->exists();

        if ($earlierUnpaid) {
            throw new InvalidArgumentException('لا يمكن تحصيل هذا القسط قبل تحصيل الأقساط السابقة عليه.');
        }

        return DB::transaction(function () use ($installment, $amount, $method, $reference) {
            $payment = app(InvoiceService::class)->recordPayment(
                $installment->plan->invoice->fresh(),
                $amount,
                $method,
                $reference ?? 'تحصيل قسط '.$installment->sequence.' — خطة '.$installment->plan->number
            );

            $installment->status = 'paid';
            $installment->paid_date = now()->format('Y-m-d');
            $installment->invoice_payment_id = $payment->id;
            $installment->save();

            $plan = $installment->plan->fresh(['installments']);
            if ($plan->isCompleted()) {
                $plan->status = 'completed';
                $plan->save();
            }

            return $payment;
        });
    }

    /**
     * ملخص لوحة التحكم: الأقساط المتأخرة والمستحقة قريبًا (خلال 7 أيام).
     * الحالة محسوبة عند القراءة — لا حاجة لأي cron.
     *
     * @return array ['overdue_count','overdue_amount','due_soon_count','due_soon_amount']
     */
    public function summary(?Carbon $asOf = null): array
    {
        $asOf ??= Carbon::today();
        $today = $asOf->copy()->startOfDay()->format('Y-m-d');
        $soonEnd = $asOf->copy()->startOfDay()->addDays(self::DUE_SOON_DAYS)->format('Y-m-d');

        $overdue = Installment::query()
            ->where('status', 'pending')
            ->whereDate('due_date', '<', $today);

        $dueSoon = Installment::query()
            ->where('status', 'pending')
            ->whereDate('due_date', '>=', $today)
            ->whereDate('due_date', '<=', $soonEnd);

        return [
            'overdue_count' => (int) $overdue->count(),
            'overdue_amount' => round((float) $overdue->sum('amount'), 2),
            'due_soon_count' => (int) $dueSoon->count(),
            'due_soon_amount' => round((float) $dueSoon->sum('amount'), 2),
        ];
    }

    /** رقم الخطة التالي: IP-YYYY-NNNN. */
    public function nextNumber(): string
    {
        return 'IP-'.now()->format('Y').'-'.str_pad((string) (InstallmentPlan::count() + 1), 4, '0', STR_PAD_LEFT);
    }
}
