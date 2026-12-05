<?php

namespace App\Http\Controllers;

use App\Models\Installment;
use App\Models\InstallmentPlan;
use App\Models\Invoice;
use App\Services\InstallmentService;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * التقسيط (v1.6): خطط تقسيط الفواتير وتحصيل الأقساط.
 *
 * القراءة تحت sales.view، والإنشاء والتحصيل تحت sales.manage (لا صلاحية
 * جديدة — المهمة نصّت على إعادة استخدام صلاحيات المبيعات الموجودة).
 */
class InstallmentsController extends Controller
{
    /** قائمة الخطط مع فلتر (الكل / نشطة / مكتملة / فيها متأخر). */
    public function index(Request $request)
    {
        $filter = $request->query('status', 'all');

        $plans = InstallmentPlan::with(['invoice', 'customer', 'installments'])
            ->when($filter === 'active', fn ($q) => $q->where('status', 'active'))
            ->when($filter === 'completed', fn ($q) => $q->where('status', 'completed'))
            ->when($filter === 'overdue', function ($q) {
                $q->where('status', 'active')
                    ->whereHas('installments', fn ($iq) => $iq
                        ->where('status', 'pending')
                        ->whereDate('due_date', '<', now()->format('Y-m-d')));
            })
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $summary = app(InstallmentService::class)->summary();

        return view('installments.index', compact('plans', 'filter', 'summary'));
    }

    /** نموذج إنشاء خطة (فاتورة مصدرة بلا خطة نشطة). */
    public function create(Request $request)
    {
        $selectedInvoice = null;
        if ($request->filled('invoice_id')) {
            $selectedInvoice = Invoice::with('customer')->find($request->query('invoice_id'));
        }

        $invoices = Invoice::with('customer')
            ->whereIn('status', ['issued', 'partially_paid', 'overdue'])
            ->whereDoesntHave('installmentPlan', fn ($q) => $q->where('status', 'active'))
            ->orderByDesc('date')
            ->get()
            ->filter(fn (Invoice $inv) => $inv->remaining() > 0);

        return view('installments.create', compact('invoices', 'selectedInvoice'));
    }

    public function store(Request $request, InstallmentService $service)
    {
        $data = $request->validate([
            'invoice_id' => 'required|exists:invoices,id',
            'installments_count' => 'required|integer|min:'.InstallmentService::MIN_COUNT.'|max:'.InstallmentService::MAX_COUNT,
            'first_due_date' => 'required|date',
            'down_payment' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        try {
            $plan = $service->createPlan(
                Invoice::findOrFail($data['invoice_id']),
                (int) $data['installments_count'],
                $data['first_due_date'],
                (float) ($data['down_payment'] ?? 0),
                $data['notes'] ?? null
            );
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors($e->getMessage());
        }

        return redirect()->route('installments.show', $plan)
            ->with('success', 'تم إنشاء خطة التقسيط '.$plan->number.' — '.$plan->installments_count.' أقساط شهرية.');
    }

    public function show(InstallmentPlan $plan)
    {
        $plan->load(['invoice.customer', 'customer', 'installments.payment']);

        return view('installments.show', compact('plan'));
    }

    /** تحصيل قسط محدَّد (المبلغ يجب أن يساوي مبلغ القسط بالضبط). */
    public function collect(Request $request, Installment $installment, InstallmentService $service)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'method' => 'required|in:cash,bank,transfer,mada',
            'reference' => 'nullable|string|max:255',
        ]);

        try {
            $service->collect($installment, (float) $data['amount'], $data['method'], $data['reference'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors($e->getMessage());
        }

        return redirect()->route('installments.show', $installment->installment_plan_id)
            ->with('success', 'تم تحصيل القسط رقم '.$installment->sequence.' ('.number_format((float) $installment->amount, 2).' ر.س) بنجاح.');
    }
}
