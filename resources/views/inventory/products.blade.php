@extends('layouts.app')

@section('title', 'المنتجات')

@section('content')
<div class="grid-kpi">
    <div class="kpi turq">
        <div class="kpi-label">عدد المنتجات</div>
        <div class="kpi-value num">{{ $products->count() }}</div>
    </div>
    <div class="kpi green">
        <div class="kpi-label">قيمة المخزون</div>
        <div class="kpi-value num">{{ number_format($stockValue, 2) }} <small>ر.س</small></div>
    </div>
    <div class="kpi amber">
        <div class="kpi-label">منتجات منخفضة المخزون</div>
        <div class="kpi-value num">{{ $lowStockCount }}</div>
    </div>
    <div class="kpi">
        <div class="kpi-label">عدد المستودعات</div>
        <div class="kpi-value num">{{ $warehousesCount }}</div>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <h2>المنتجات</h2>
        <a href="{{ route('inventory.products.create') }}" class="btn btn-primary">+ إضافة منتج</a>
    </div>

    @if($products->isEmpty())
        <p class="empty">لا توجد منتجات بعد. ابدأ بإضافة أول منتج.</p>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>رمز المنتج</th>
                    <th>الاسم</th>
                    <th>الفئة</th>
                    <th>سعر التكلفة</th>
                    <th>سعر البيع</th>
                    <th>المخزون الحالي</th>
                    <th>قيمة المخزون</th>
                    <th>الحالة</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach($products as $product)
                    @php $stock = $product->currentStock(); @endphp
                    <tr>
                        <td class="num">{{ $product->sku }}</td>
                        <td><a href="{{ route('inventory.products.show', $product) }}">{{ $product->name }}</a></td>
                        <td>{{ $product->category ?? '—' }}</td>
                        <td class="num">{{ number_format($product->cost_price, 2) }} ر.س</td>
                        <td class="num">{{ number_format($product->sale_price, 2) }} ر.س</td>
                        <td>
                            <span class="num">{{ $stock }}</span>
                            @if($stock <= $product->reorder_level)
                                <span class="badge badge-red">منخفض</span>
                            @endif
                        </td>
                        <td class="num">{{ number_format($product->stockValue(), 2) }} ر.س</td>
                        <td>
                            @if($product->is_active)
                                <span class="badge badge-green">نشط</span>
                            @else
                                <span class="badge badge-gray">غير نشط</span>
                            @endif
                        </td>
                        <td>
                            <a href="{{ route('inventory.products.edit', $product) }}" class="btn btn-sm btn-outline">تعديل</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>
@endsection
