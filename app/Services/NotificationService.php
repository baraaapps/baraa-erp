<?php

namespace App\Services;

use App\Mail\NotificationMail;
use App\Models\Employee;
use App\Models\Installment;
use App\Models\Invoice;
use App\Models\Notification;
use App\Models\Payroll;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * خدمة الإشعارات (v1.10).
 *
 * الأنواع الأربعة تُولَّد من بيانات حقيقية فقط:
 *  - low_stock: StockService::lowStockProducts() (المخزون الكلي <= حد إعادة الطلب)
 *  - overdue_invoice: أعمار العملاء من ReportService::receivablesAging()
 *    (فاتورة مصدرة متبقٍّ عليها مبلغ وتاريخ استحقاقها مضى)
 *  - payroll_due: لا توجد رواتب مُنشأة للشهر الحالي بعد
 *  - overdue_installment: Installment::isOverdue() (قسط معلَّق مضى تاريخه)
 *
 * صف واحد لكل مستخدم مستلِم (فحالة القراءة خاصة بكل مستخدم)،
 * ولا يُنشأ إشعار مكرر لنفس (المستخدم + نوع + سجل) — dedup_key.
 * البريد يُرسل لنفس بيانات الإشعار؛ في هذه البيئة مشغّل البريد log
 * فيُسجَّل ولا يُرسَل فعليًا، ويُوثَّق ذلك بصراحة.
 */
class NotificationService
{
    /** المستلِمون داخل التطبيق حسب الدور، لكل نوع. */
    public const AUDIENCES = [
        'low_stock' => ['admin', 'warehouse'],
        'overdue_invoice' => ['admin', 'accountant', 'sales'],
        'overdue_installment' => ['admin', 'accountant', 'sales'],
        'payroll_due' => ['admin', 'accountant'],
    ];

    /** من يستلم البريد الإلكتروني (أضيق من مستلِمي التطبيق): */
    public const EMAIL_ROLES = [
        'low_stock' => ['warehouse'],
        'overdue_invoice' => ['admin', 'accountant'],
        'overdue_installment' => ['admin', 'accountant'],
        'payroll_due' => ['admin', 'accountant'],
    ];

    /** فحص كل الأنواع الأربعة. يعيد عدد الإشعارات الجديدة لكل نوع. */
    public function scanAll(?Carbon $asOf = null): array
    {
        if (! Schema::hasTable('notifications')) {
            return ['low_stock' => 0, 'overdue_invoice' => 0, 'payroll_due' => 0, 'overdue_installment' => 0];
        }

        return [
            'low_stock' => $this->scanLowStock(),
            'overdue_invoice' => $this->scanOverdueInvoices($asOf),
            'payroll_due' => $this->scanPayrollDue($asOf),
            'overdue_installment' => $this->scanOverdueInstallments($asOf),
        ];
    }

    /** مخزون منخفض: منتج مخزونه الكلي عند حد إعادة الطلب أو دونه. */
    public function scanLowStock(): int
    {
        $created = 0;
        $stock = app(StockService::class);

        foreach ($stock->lowStockProducts() as $product) {
            $current = $stock->currentStock($product->id);
            $severity = $current <= 0 ? 'danger' : 'warning';

            $created += $this->notifyAll('low_stock', [
                'title' => 'مخزون منخفض: '.$product->name,
                'message' => 'المخزون الحالي للمنتج '.$product->name.' ('.$product->sku.') هو '.$current.' وحدة، وهو عند حد إعادة الطلب ('.$product->reorder_level.' وحدة) أو دونه.',
                'severity' => $severity,
                'related_type' => 'product',
                'related_id' => $product->id,
                'url' => route('inventory.products.show', $product->id),
                'dedup_key' => 'low_stock:product:'.$product->id,
            ]);
        }

        return $created;
    }

    /** فواتير متأخرة: من أعمار ذمم العملاء (ReportService) — بلا اختراع أرقام. */
    public function scanOverdueInvoices(?Carbon $asOf = null): int
    {
        $created = 0;
        $asOf ??= Carbon::today();
        $aging = app(ReportService::class)->receivablesAging($asOf);

        foreach ($aging['rows'] as $row) {
            foreach ($row['documents'] as $doc) {
                if (($doc['days_overdue'] ?? 0) <= 0) {
                    continue;
                }

                $invoice = Invoice::where('number', $doc['number'])->first();
                if (! $invoice) {
                    continue;
                }

                $days = (int) $doc['days_overdue'];
                $created += $this->notifyAll('overdue_invoice', [
                    'title' => 'فاتورة متأخرة: '.$invoice->number,
                    'message' => 'فاتورة '.$invoice->number.' للعميل '.($row['party_name'] ?? '—').' متأخرة '.$days.' يومًا، والمتبقي عليها '.number_format((float) $doc['remaining'], 2).' ر.س.',
                    'severity' => $days > 30 ? 'danger' : 'warning',
                    'related_type' => 'invoice',
                    'related_id' => $invoice->id,
                    'url' => route('sales.invoices.show', $invoice->id),
                    'dedup_key' => 'overdue_invoice:invoice:'.$invoice->id,
                ]);
            }
        }

        return $created;
    }

    /**
     * رواتب مستحقة: لم تُنشأ رواتب الشهر الحالي بعد لأي موظف،
     * والشهر يستحق خلال 7 أيام (أو انتهى) — إشعار واحد للشهر كله.
     */
    public function scanPayrollDue(?Carbon $asOf = null): int
    {
        $asOf ??= Carbon::today();
        $month = $asOf->format('Y-m');
        $activeEmployees = Employee::where('is_active', true)->count();

        if ($activeEmployees === 0) {
            return 0;
        }

        if (Payroll::where('month', $month)->exists()) {
            return 0;
        }

        $monthEnd = $asOf->copy()->endOfMonth();
        $daysToEnd = $asOf->copy()->startOfDay()->diffInDays($monthEnd->copy()->startOfDay(), false);
        $severity = $daysToEnd <= 7 ? 'warning' : 'info';

        return $this->notifyAll('payroll_due', [
            'title' => 'رواتب شهر '.$month.' لم تُنشأ بعد',
            'message' => 'لم تُنشأ رواتب شهر '.$month.' بعد لـ '.$activeEmployees.' موظفًا نشطًا. تنتهي مهلة الشهر في '.$monthEnd->format('Y-m-d').'.',
            'severity' => $severity,
            'related_type' => 'payroll_month',
            'related_id' => null,
            'url' => route('hr.payrolls'),
            'dedup_key' => 'payroll_due:'.$month,
        ]);
    }

    /** أقساط متأخرة: قسط معلَّق مضى تاريخ استحقاقه. */
    public function scanOverdueInstallments(?Carbon $asOf = null): int
    {
        $created = 0;
        $asOf ??= Carbon::today();

        $overdue = Installment::with(['plan.invoice', 'plan.customer'])
            ->where('status', 'pending')
            ->whereDate('due_date', '<', $asOf->format('Y-m-d'))
            ->orderBy('due_date')
            ->get();

        foreach ($overdue as $installment) {
            $days = $asOf->copy()->startOfDay()->diffInDays(
                Carbon::parse($installment->due_date)->startOfDay(), false
            );
            $days = abs($days);
            $plan = $installment->plan;

            $created += $this->notifyAll('overdue_installment', [
                'title' => 'قسط متأخر: '.$plan->number,
                'message' => 'القسط رقم '.$installment->sequence.' من خطة '.$plan->number.' للعميل '.($plan->customer?->name ?? '—').' متأخر '.$days.' يومًا، وقيمته '.number_format((float) $installment->amount, 2).' ر.س (استحقاق '.Carbon::parse($installment->due_date)->format('Y-m-d').').',
                'severity' => $days > 30 ? 'danger' : 'warning',
                'related_type' => 'installment',
                'related_id' => $installment->id,
                'url' => route('installments.show', $plan->id),
                'dedup_key' => 'overdue_installment:installment:'.$installment->id,
            ]);
        }

        return $created;
    }

    /** عدد الإشعارات غير المقروءة لمستخدم. */
    public function unreadCount(User $user): int
    {
        if (! Schema::hasTable('notifications')) {
            return 0;
        }

        return $user->notifications()->whereNull('read_at')->count();
    }

    /** أحدث الإشعارات غير المقروءة لمستخدم (لجرس الشريط العلوي). */
    public function latestUnread(User $user, int $limit = 5): Collection
    {
        if (! Schema::hasTable('notifications')) {
            return collect();
        }

        return $user->notifications()->whereNull('read_at')->orderByDesc('created_at')->limit($limit)->get();
    }

    /** مستلِمو نوع ما داخل التطبيق (حسب الدور). */
    public function recipientsFor(string $type): Collection
    {
        $roles = self::AUDIENCES[$type] ?? ['admin'];

        return User::whereHas('roles', fn ($q) => $q->whereIn('name', $roles))
            ->orderBy('id')->get();
    }

    /** إنشاء الإشعار لكل مستلِم (مع منع التكرار) + البريد لمن يستحقه. */
    protected function notifyAll(string $type, array $data): int
    {
        $created = 0;

        foreach ($this->recipientsFor($type) as $user) {
            if ($this->createForUser($user, $type, $data)) {
                $created++;
            }
        }

        return $created;
    }

    /** إنشاء إشعار واحد لمستخدم (null إن كان موجودًا بالفعل). */
    public function createForUser(User $user, string $type, array $data): ?Notification
    {
        $existing = Notification::where('user_id', $user->id)
            ->where('dedup_key', $data['dedup_key'])
            ->first();

        if ($existing) {
            return null;
        }

        $notification = Notification::create([
            'user_id' => $user->id,
            'type' => $type,
            'title' => $data['title'],
            'message' => $data['message'],
            'severity' => $data['severity'] ?? 'info',
            'related_type' => $data['related_type'] ?? null,
            'related_id' => $data['related_id'] ?? null,
            'url' => $data['url'] ?? null,
            'dedup_key' => $data['dedup_key'],
        ]);

        if ($this->userHasEmailRole($user, $type)) {
            $this->sendEmail($notification, $user);
        }

        return $notification;
    }

    protected function userHasEmailRole(User $user, string $type): bool
    {
        $roles = self::EMAIL_ROLES[$type] ?? [];

        return $user->roles()->whereIn('name', $roles)->exists();
    }

    /**
     * إرسال البريد للمستخدِم وتسجيل التسليم بصراحة: يُسجَّل وقت الإرسال
     * وعنوان المستلِم فقط عند نجاح الإرسال الفعلي عبر المشغّل؛
     * وعند الفشل يبقى email_sent_at فارغًا ولا يُدَّعى إرسال.
     */
    public function sendEmail(Notification $notification, User $user): bool
    {
        try {
            Mail::to($user->email)->send(new NotificationMail($notification));
        } catch (Throwable) {
            return false;
        }

        $notification->update([
            'email_sent_at' => now(),
            'email_recipients' => json_encode([$user->email], JSON_UNESCAPED_UNICODE),
        ]);

        return true;
    }
}
