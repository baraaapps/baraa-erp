@extends('layouts.app')

@section('title', 'حركات المخزون')

@section('content')
<div class="card">
    <div class="card-head">
        <h2>حركات المخزون</h2>
    </div>

    @if($movements->isEmpty())
        <p class="empty">لا توجد حركات مخزون بعد.</p>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>التاريخ</th>
                    <th>المنتج</th>
                    <th>المستودع</th>
                    <th>النوع</th>
                    <th>الكمية</th>
                    <th>تكلفة الوحدة</th>
                    <th>المرجع</th>
                    <th>ملاحظات</th>
                </tr>
            </thead>
            <tbody>
                @foreach($movements as $movement)
                    <tr>
                        <td class="num">{{ $movement->created_at->format('Y-m-d H:i') }}</td>
                        <td>
                            @if($movement->product)
                                <a href="{{ route('inventory.products.show', $movement->product) }}">{{ $movement->product->name }}</a>
                            @else
                                —
                            @endif
                        </td>
                        <td>{{ $movement->warehouse->name ?? '—' }}</td>
                        <td>
                            @if($movement->type === 'in')
                                <span class="badge badge-green">وارد</span>
                            @else
                                <span class="badge badge-red">صادر</span>
                            @endif
                        </td>
                        <td class="num">{{ $movement->quantity }}</td>
                        <td class="num">{{ $movement->unit_cost !== null ? number_format($movement->unit_cost, 2).' ر.س' : '—' }}</td>
                        <td>{{ $movement->reference_type ?? '—' }}</td>
                        <td>{{ $movement->notes ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="mt">{{ $movements->links() }}</div>
    @endif
</div>
@endsection
