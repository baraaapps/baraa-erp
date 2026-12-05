@extends('layouts.app')

@section('title', 'مرتجع مبيعات جديد')

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>مرتجع مبيعات جديد (إشعار دائن)</h2>
            <p class="sub">اختر الفاتورة المصدرة ثم حدّد الكميات المرتجعة من كل بند — لا يمكن إرجاع أكثر من الكمية المُفوترة.</p>
        </div>
        <a href="{{ route('sales.returns') }}" class="btn">عودة للمرتجعات</a>
    </div>

    <form method="GET" action="{{ route('sales.returns.create') }}" class="filter-row">
        <label>
            <span>الفاتورة المصدرة</span>
            <select name="invoice_id" class="form-control" onchange="this.form.submit()">
                <option value="">— اختر فاتورة —</option>
                @foreach($invoices as $inv)
                    <option value="{{ $inv->id }}" {{ $invoice && $invoice->id === $inv->id ? 'selected' : '' }}>
                        {{ $inv->number }} — {{ $inv->customer->name ?? '—' }} ({{ number_format($inv->total, 2) }} ر.س)
                    </option>
                @endforeach
            </select>
        </label>
    </form>

    @if($invoice)
        @php
            $hasReturnable = $invoice->lines->contains(fn ($l) => $invoice->returnableQuantityForLine($l) > 0);
        @endphp

        <p class="mt">
            <strong>العميل:</strong> {{ $invoice->customer->name ?? '—' }}
            &nbsp;|&nbsp; <strong>تاريخ الفاتورة:</strong> <span class="num">{{ $invoice->date->format('Y-m-d') }}</span>
            &nbsp;|&nbsp; <strong>إجمالي الفاتورة:</strong> <span class="num">{{ number_format($invoice->total, 2) }} ر.س</span>
            &nbsp;|&nbsp; <strong>المرتجع سابقًا:</strong> <span class="num">{{ number_format($invoice->returned_amount, 2) }} ر.س</span>
        </p>

        @if(! $hasReturnable)
            <div class="alert alert-danger">كل بنود هذه الفاتورة مُرتجعة بالكامل — لا توجد كميات قابلة للإرجاع.</div>
        @else
        <form method="POST" action="{{ route('sales.returns.store') }}">
            @csrf
            <input type="hidden" name="invoice_id" value="{{ $invoice->id }}">

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>البيان</th>
                            <th>المنتج</th>
                            <th>الكمية المُفوترة</th>
                            <th>المُرتجع سابقًا</th>
                            <th>القابل للإرجاع</th>
                            <th>سعر الوحدة</th>
                            <th>الكمية المرتجعة</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($invoice->lines as $i => $line)
                            @php $returnable = $invoice->returnableQuantityForLine($line); @endphp
                            <tr>
                                <td>{{ $line->description }}</td>
                                <td>{{ $line->product->name ?? '—' }}</td>
                                <td class="num">{{ $line->quantity }}</td>
                                <td class="num">{{ $invoice->returnedQuantityForLine($line->id) }}</td>
                                <td class="num"><strong>{{ $returnable }}</strong></td>
                                <td class="num">{{ number_format($line->unit_price, 2) }} ر.س</td>
                                <td>
                                    @if($returnable > 0)
                                        <input type="hidden" name="lines[{{ $i }}][invoice_line_id]" value="{{ $line->id }}">
                                        <input type="number" name="lines[{{ $i }}][quantity]" class="form-control" style="max-width:110px"
                                               min="0" max="{{ $returnable }}" value="0">
                                    @else
                                        <span class="muted">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="grid-2 mt">
                <label>
                    <span>تاريخ المرتجع</span>
                    <input type="date" name="date" class="form-control" value="{{ now()->format('Y-m-d') }}" required>
                </label>
                <label>
                    <span>ملاحظات (سبب الإرجاع)</span>
                    <input type="text" name="notes" class="form-control" placeholder="مثال: بضاعة تالفة / خطأ في الطلب">
                </label>
            </div>

            <div class="mt">
                <button type="submit" class="btn btn-primary">إنشاء المرتجع وترحيل القيد العكسي</button>
                <a href="{{ route('sales.invoices.show', $invoice) }}" class="btn">إلغاء</a>
            </div>
        </form>
        @endif
    @endif
</div>
@endsection
