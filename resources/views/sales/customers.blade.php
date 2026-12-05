@extends('layouts.app')

@section('title', 'العملاء')

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>العملاء</h2>
            <p class="sub">قائمة عملاء الشركة وأرصدتهم المستحقة.</p>
        </div>
        <a href="{{ route('sales.customers.create') }}" class="btn btn-primary">+ عميل جديد</a>
    </div>

    @if($customers->isEmpty())
        <p class="empty">لا يوجد عملاء بعد — أضف أول عميل.</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>الاسم</th>
                        <th>الهاتف</th>
                        <th>البريد الإلكتروني</th>
                        <th>المدينة</th>
                        <th>الرقم الضريبي</th>
                        <th>قائمة الأسعار</th>
                        <th>الفواتير</th>
                        <th>الرصيد المستحق</th>
                        <th>الحالة</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($customers as $customer)
                        <tr>
                            <td class="strong">{{ $customer->name }}</td>
                            <td class="num">{{ $customer->phone ?? '—' }}</td>
                            <td>{{ $customer->email ?? '—' }}</td>
                            <td>{{ $customer->city ?? '—' }}</td>
                            <td class="num">{{ $customer->vat_number ?? '—' }}</td>
                            <td>
                                @if(auth()->user()?->hasPermission('sales.manage'))
                                    <form method="POST" action="{{ route('sales.customers.assign-price-list', $customer) }}" class="price-list-assign">
                                        @csrf
                                        <select name="price_list_id" class="form-control" onchange="this.form.submit()">
                                            <option value="">السعر القياسي</option>
                                            @foreach($priceLists as $list)
                                                <option value="{{ $list->id }}" {{ (int) $customer->price_list_id === (int) $list->id ? 'selected' : '' }}>{{ $list->name }}</option>
                                            @endforeach
                                        </select>
                                    </form>
                                @else
                                    {{ $customer->priceList->name ?? 'السعر القياسي' }}
                                @endif
                            </td>
                            <td class="num">{{ $customer->invoices_count }}</td>
                            <td class="num">{{ number_format($customer->balance(), 2) }} ر.س</td>
                            <td>
                                @if($customer->is_active)
                                    <span class="badge badge-green">نشط</span>
                                @else
                                    <span class="badge badge-gray">غير نشط</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
