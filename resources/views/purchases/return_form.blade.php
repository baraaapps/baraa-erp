@extends('layouts.app')

@section('title', 'مرتجع مشتريات جديد')

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>مرتجع مشتريات جديد (إشعار مدين)</h2>
            <p class="sub">اختر فاتورة المورد المستلمة ثم حدّد الكميات المرتجعة من كل بند — لا يمكن إرجاع أكثر من الكمية المُستلمة.</p>
        </div>
        <a href="{{ route('purchases.returns') }}" class="btn">عودة للمرتجعات</a>
    </div>

    <form method="GET" action="{{ route('purchases.returns.create') }}" class="filter-row">
        <label>
            <span>فاتورة المورد المستلمة</span>
            <select name="supplier_bill_id" class="form-control" onchange="this.form.submit()">
                <option value="">— اختر فاتورة —</option>
                @foreach($bills as $b)
                    <option value="{{ $b->id }}" {{ $bill && $bill->id === $b->id ? 'selected' : '' }}>
                        {{ $b->number }} — {{ $b->supplier->name ?? '—' }} ({{ number_format($b->total, 2) }} ر.س)
                    </option>
                @endforeach
            </select>
        </label>
    </form>

    @if($bill)
        @php
            $hasReturnable = $bill->lines->contains(fn ($l) => $bill->returnableQuantityForLine($l) > 0);
        @endphp

        <p class="mt">
            <strong>المورد:</strong> {{ $bill->supplier->name ?? '—' }}
            &nbsp;|&nbsp; <strong>تاريخ الفاتورة:</strong> <span class="num">{{ $bill->date->format('Y-m-d') }}</span>
            &nbsp;|&nbsp; <strong>إجمالي الفاتورة:</strong> <span class="num">{{ number_format($bill->total, 2) }} ر.س</span>
            &nbsp;|&nbsp; <strong>المرتجع سابقًا:</strong> <span class="num">{{ number_format($bill->returned_amount, 2) }} ر.س</span>
        </p>

        @if(! $hasReturnable)
            <div class="alert alert-danger">كل بنود هذه الفاتورة مُرتجعة بالكامل — لا توجد كميات قابلة للإرجاع.</div>
        @else
        <form method="POST" action="{{ route('purchases.returns.store') }}">
            @csrf
            <input type="hidden" name="supplier_bill_id" value="{{ $bill->id }}">

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>البيان</th>
                            <th>المنتج</th>
                            <th>الكمية المُستلمة</th>
                            <th>المُرتجع سابقًا</th>
                            <th>القابل للإرجاع</th>
                            <th>سعر الوحدة</th>
                            <th>الكمية المرتجعة</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($bill->lines as $i => $line)
                            @php $returnable = $bill->returnableQuantityForLine($line); @endphp
                            <tr>
                                <td>{{ $line->description }}</td>
                                <td>{{ $line->product->name ?? '—' }}</td>
                                <td class="num">{{ $line->quantity }}</td>
                                <td class="num">{{ $bill->returnedQuantityForLine($line->id) }}</td>
                                <td class="num"><strong>{{ $returnable }}</strong></td>
                                <td class="num">{{ number_format($line->unit_price, 2) }} ر.س</td>
                                <td>
                                    @if($returnable > 0)
                                        <input type="hidden" name="lines[{{ $i }}][bill_line_id]" value="{{ $line->id }}">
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
                    <input type="text" name="notes" class="form-control" placeholder="مثال: بضاعة معيبة / كمية زائدة">
                </label>
            </div>

            <div class="mt">
                <button type="submit" class="btn btn-primary">إنشاء المرتجع وترحيل القيد العكسي</button>
                <a href="{{ route('purchases.bills.show', $bill) }}" class="btn">إلغاء</a>
            </div>
        </form>
        @endif
    @endif
</div>
@endsection
