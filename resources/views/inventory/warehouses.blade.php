@extends('layouts.app')

@section('title', 'المستودعات')

@section('content')
<div class="card">
    <div class="card-head">
        <h2>المستودعات</h2>
    </div>

    @if($warehouses->isEmpty())
        <p class="empty">لا توجد مستودعات بعد.</p>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>الاسم</th>
                    <th>المدينة</th>
                    <th>عدد الحركات</th>
                    <th>إجمالي الوحدات المخزنة</th>
                    <th>الحالة</th>
                </tr>
            </thead>
            <tbody>
                @foreach($warehouses as $warehouse)
                    <tr>
                        <td>{{ $warehouse->name }}</td>
                        <td>{{ $warehouse->city ?? '—' }}</td>
                        <td class="num">{{ $warehouse->movements()->count() }}</td>
                        <td class="num">{{ $warehouse->currentStock() }}</td>
                        <td>
                            @if($warehouse->is_active)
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
