@extends('layouts.app')

@section('title', 'قائمة الأسعار: '.$priceList->name)

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>قائمة الأسعار: {{ $priceList->name }}</h2>
            <p class="sub">{{ $priceList->description ?? '—' }} — {{ $priceList->items->count() }} منتجًا مُسعَّرًا — {{ $priceList->customers->count() }} عميلًا مرتبطًا.</p>
        </div>
        @if($priceList->is_active)
            <span class="badge badge-green">نشطة</span>
        @else
            <span class="badge badge-gray">متوقفة</span>
        @endif
    </div>

    @if($priceList->items->isEmpty())
        <p class="empty">لا توجد أسعار في هذه القائمة بعد — أضف سعر منتج من النموذج بالأسفل.</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>المنتج</th>
                        <th>السعر القياسي</th>
                        <th>سعر القائمة</th>
                        <th>الفرق</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($priceList->items as $item)
                        <tr>
                            <td class="strong">{{ $item->product->name ?? '—' }}</td>
                            <td class="num">{{ number_format($item->product->sale_price ?? 0, 2) }} ر.س</td>
                            <td class="num">{{ number_format($item->price, 2) }} ر.س</td>
                            <td class="num">
                                @php $diff = (float) $item->price - (float) ($item->product->sale_price ?? 0); @endphp
                                @if($diff < 0)
                                    <span class="badge badge-green">{{ number_format($diff, 2) }} ر.س</span>
                                @elseif($diff > 0)
                                    <span class="badge badge-amber">+{{ number_format($diff, 2) }} ر.س</span>
                                @else
                                    —
                                @endif
                            </td>
                            <td>
                                @if(auth()->user()?->hasPermission('sales.manage'))
                                    <form method="POST" action="{{ route('pricing.price-lists.items.destroy', [$priceList, $item]) }}" style="display:inline" onsubmit="return confirm('حذف سعر هذا المنتج من القائمة؟')">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-danger">حذف</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

@if(auth()->user()?->hasPermission('sales.manage'))
<div class="card">
    <h2>إضافة / تحديث سعر منتج</h2>
    <p class="sub">إن كان للمنتج سعر في القائمة بالفعل فسيُحدَّث بالقيمة الجديدة.</p>
    <form method="POST" action="{{ route('pricing.price-lists.items.store', $priceList) }}">
        @csrf
        <div class="form-row">
            <div class="form-group">
                <label for="product_id">المنتج *</label>
                <select id="product_id" name="product_id" class="form-control" required>
                    <option value="">— اختر المنتج —</option>
                    @foreach($products as $product)
                        <option value="{{ $product->id }}">{{ $product->name }} — السعر القياسي {{ number_format($product->sale_price, 2) }} ر.س</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label for="price">السعر في القائمة (ر.س) *</label>
                <input type="number" step="0.01" min="0" id="price" name="price" class="form-control" value="{{ old('price') }}" required>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">حفظ السعر</button>
    </form>
</div>
@endif

@if($priceList->customers->isNotEmpty())
<div class="card">
    <h2>العملاء المرتبطون بهذه القائمة</h2>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr><th>العميل</th><th>المدينة</th><th>الرصيد المستحق</th></tr>
            </thead>
            <tbody>
                @foreach($priceList->customers as $customer)
                    <tr>
                        <td class="strong">{{ $customer->name }}</td>
                        <td>{{ $customer->city ?? '—' }}</td>
                        <td class="num">{{ number_format($customer->balance(), 2) }} ر.س</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

<div class="mt">
    <a href="{{ route('pricing.price-lists') }}" class="btn">عودة لقوائم الأسعار</a>
</div>
@endsection
