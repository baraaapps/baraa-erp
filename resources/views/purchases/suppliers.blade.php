@extends('layouts.app')

@section('title', 'الموردون')

@section('content')
<div class="card">
    <div class="card-head">
        <h2>الموردون</h2>
        <a href="{{ route('purchases.suppliers.create') }}" class="btn btn-primary">+ إضافة مورد</a>
    </div>

    @if($suppliers->isEmpty())
        <p class="empty">لا يوجد موردون بعد.</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr><th>الاسم</th><th>الجوال</th><th>البريد الإلكتروني</th><th>المدينة</th><th>الرقم الضريبي</th><th>أوامر الشراء</th><th>الفواتير</th><th>الحالة</th></tr>
                </thead>
                <tbody>
                @foreach($suppliers as $supplier)
                    <tr>
                        <td>{{ $supplier->name }}</td>
                        <td class="num">{{ $supplier->phone ?? '—' }}</td>
                        <td>{{ $supplier->email ?? '—' }}</td>
                        <td>{{ $supplier->city ?? '—' }}</td>
                        <td class="num">{{ $supplier->vat_number ?? '—' }}</td>
                        <td class="num">{{ $supplier->purchase_orders_count }}</td>
                        <td class="num">{{ $supplier->bills_count }}</td>
                        <td>
                            @if($supplier->is_active)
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
