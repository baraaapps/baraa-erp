@extends('layouts.app')

@section('title', $product->name)

@section('content')
<div class="grid-kpi">
    <div class="kpi turq">
        <div class="kpi-label">المخزون الإجمالي</div>
        <div class="kpi-value num">{{ $totalStock }} <small>{{ $product->unit }}</small></div>
    </div>
    <div class="kpi green">
        <div class="kpi-label">قيمة المخزون (بالتكلفة)</div>
        <div class="kpi-value num">{{ number_format($stockValue, 2) }} <small>ر.س</small></div>
    </div>
    <div class="kpi">
        <div class="kpi-label">سعر البيع</div>
        <div class="kpi-value num">{{ number_format($product->sale_price, 2) }} <small>ر.س</small></div>
    </div>
    <div class="kpi {{ $totalStock <= $product->reorder_level ? 'red' : 'amber' }}">
        <div class="kpi-label">حد إعادة الطلب</div>
        <div class="kpi-value num">{{ $product->reorder_level }}</div>
        <div class="kpi-note">{{ $totalStock <= $product->reorder_level ? 'المخزون منخفض — يحتاج إعادة طلب' : 'المخزون ضمن الحد الآمن' }}</div>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <h2>{{ $product->name }}</h2>
        <a href="{{ route('inventory.products.edit', $product) }}" class="btn btn-outline">تعديل المنتج</a>
    </div>
    <p class="sub">
        رمز المنتج: <span class="num">{{ $product->sku }}</span>
        @if($product->category) • الفئة: {{ $product->category }} @endif
        • وحدة القياس: {{ $product->unit }}
        • ضريبة القيمة المضافة: <span class="num">{{ number_format($product->vat_rate, 2) }}%</span>
        • الحالة: {{ $product->is_active ? 'نشط' : 'غير نشط' }}
    </p>
    @if($product->description)
        <p>{{ $product->description }}</p>
    @endif
    <p class="small muted">سعر التكلفة: <span class="num">{{ number_format($product->cost_price, 2) }} ر.س</span></p>
</div>

<div class="card">
    <h2>المخزون حسب المستودع</h2>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>المستودع</th>
                    <th>المدينة</th>
                    <th>الكمية</th>
                </tr>
            </thead>
            <tbody>
                @forelse($warehouses as $warehouse)
                    <tr>
                        <td>{{ $warehouse->name }}</td>
                        <td>{{ $warehouse->city ?? '—' }}</td>
                        <td class="num">{{ $stockPerWarehouse[$warehouse->id] ?? 0 }} {{ $product->unit }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="empty">لا توجد مستودعات بعد.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <h2>حركات المخزون</h2>
    @if($movements->isEmpty())
        <p class="empty">لا توجد حركات مخزون لهذا المنتج بعد.</p>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>التاريخ</th>
                    <th>النوع</th>
                    <th>المستودع</th>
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
                            @if($movement->type === 'in')
                                <span class="badge badge-green">وارد</span>
                            @else
                                <span class="badge badge-red">صادر</span>
                            @endif
                        </td>
                        <td>{{ $movement->warehouse->name ?? '—' }}</td>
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
