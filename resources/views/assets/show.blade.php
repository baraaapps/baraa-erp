@extends('layouts.app')

@section('title', 'الأصل: '.$asset->name)

@section('content')
<div class="card">
    <div class="card-head">
        <h2>{{ $asset->name }}</h2>
        @if($asset->isDisposed())
            <span class="badge badge-gray">مستبعد {{ $asset->disposed_at?->format('Y-m-d') }}</span>
        @else
            <span class="badge badge-green">قيد الاستخدام</span>
        @endif
    </div>

    <div class="grid-kpi">
        <div class="kpi">
            <div class="kpi-label">التكلفة (ر.س)</div>
            <div class="kpi-value">{{ number_format($asset->purchase_cost, 2) }}</div>
        </div>
        <div class="kpi">
            <div class="kpi-label">القسط الشهري (ر.س)</div>
            <div class="kpi-value">{{ number_format($asset->monthlyAmount(), 2) }}</div>
        </div>
        <div class="kpi">
            <div class="kpi-label">مجمع الإهلاك (ر.س)</div>
            <div class="kpi-value">{{ number_format($asset->accumulatedDepreciation(), 2) }}</div>
        </div>
        <div class="kpi">
            <div class="kpi-label">القيمة الدفترية (ر.س)</div>
            <div class="kpi-value">{{ number_format($asset->bookValue(), 2) }}</div>
        </div>
    </div>

    <div class="table-wrap" style="margin-top:18px">
        <table class="table">
            <tbody>
                <tr><th>الفئة</th><td>{{ $asset->categoryLabel() }}</td><th>حساب الأصل</th><td class="num">{{ $asset->account_code }}</td></tr>
                <tr><th>تاريخ الشراء</th><td>{{ $asset->purchase_date->format('Y-m-d') }}</td><th>الموقع</th><td>{{ $asset->location ?? '—' }}</td></tr>
                <tr><th>العمر الإنتاجي</th><td>{{ $asset->useful_life_months }} شهر ({{ $asset->firstMonth() }} ← {{ $asset->lastMonth() }})</td><th>القيمة المتبقية</th><td class="num">{{ number_format($asset->residual_value, 2) }} ر.س</td></tr>
                @if($asset->isDisposed())
                    <tr><th>تاريخ الاستبعاد</th><td>{{ $asset->disposed_at?->format('Y-m-d') }}</td><th>سعر البيع</th><td class="num">{{ number_format($asset->disposal_price ?? 0, 2) }} ر.س</td></tr>
                @endif
            </tbody>
        </table>
    </div>

    <h3 style="margin-top:24px">جدول الإهلاك</h3>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>الشهر</th>
                    <th>المبلغ (ر.س)</th>
                    <th>الحالة</th>
                    <th>القيد</th>
                </tr>
            </thead>
            <tbody>
                @foreach($schedule as $row)
                    <tr>
                        <td class="num">{{ $row['month'] }}</td>
                        <td class="num">{{ number_format($row['expected'], 2) }}</td>
                        <td>
                            @if($row['status'] === 'posted')
                                <span class="badge badge-green">مُرحَّل</span>
                            @elseif($row['status'] === 'stopped')
                                <span class="badge badge-gray">متوقف (استبعاد)</span>
                            @else
                                <span class="badge badge-amber">مجدول</span>
                            @endif
                        </td>
                        <td>
                            @if($row['posted']?->journalEntry)
                                <a href="{{ route('accounting.journal.show', $row['posted']->journalEntry) }}">{{ $row['posted']->journalEntry->number }}</a>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if(! $asset->isDisposed() && auth()->user()?->hasPermission('accounting.manage'))
        <h3 style="margin-top:24px">استبعاد الأصل</h3>
        <form method="POST" action="{{ route('assets.dispose', $asset) }}">
            @csrf
            <div class="form-row">
                <div class="form-group">
                    <label for="sale_price">سعر البيع (ر.س) — اتركه فارغًا للشطب بدون مقابل</label>
                    <input type="number" step="0.01" min="0" id="sale_price" name="sale_price" class="form-control" value="{{ old('sale_price') }}" placeholder="مثال: 20000">
                    <p class="hint">يُقارن بالقيمة الدفترية ({{ number_format($asset->bookValue(), 2) }} ر.س): الفرق ربح (4020) أو خسارة (5040).</p>
                </div>
                <div class="form-group">
                    <label for="date">تاريخ الاستبعاد *</label>
                    <input type="date" id="date" name="date" class="form-control" value="{{ old('date', now()->format('Y-m-d')) }}" required>
                </div>
                <div class="form-group">
                    <label for="payment_method">طريقة تحصيل المقابل *</label>
                    <select id="payment_method" name="payment_method" class="form-control" required>
                        <option value="cash">نقدًا — الصندوق (1010)</option>
                        <option value="bank">بنك — الراجحي (1020)</option>
                    </select>
                </div>
            </div>
            <button type="submit" class="btn btn-primary" onclick="return confirm('تأكيد استبعاد هذا الأصل؟ سيُرحَّل قيد الاستبعاد ويتوقف الإهلاك نهائيًا.')">استبعاد الأصل وترحيل القيد</button>
        </form>
    @endif

    <div style="margin-top:18px">
        <a href="{{ route('assets.index') }}" class="btn btn-outline">← العودة إلى سجل الأصول</a>
    </div>
</div>
@endsection
