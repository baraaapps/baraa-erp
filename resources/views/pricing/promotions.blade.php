@extends('layouts.app')

@section('title', 'العروض الترويجية')

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>العروض الترويجية</h2>
            <p class="sub">خصومات مؤقتة بنسبة مئوية — على منتج محدد أو كل المنتجات — تُطبَّق تلقائيًا على الفواتير ونقاط البيع ما دامت سارية (بين تاريخي البداية والنهاية ومفعَّلة). العرض الساري يظهر أيضًا في نموذج الفاتورة وشاشة نقاط البيع.</p>
        </div>
    </div>

    @if($promotions->isEmpty())
        <p class="empty">لا توجد عروض ترويجية بعد — أنشئ أول عرض من النموذج بالأسفل.</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>العرض</th>
                        <th>النسبة</th>
                        <th>النطاق</th>
                        <th>من</th>
                        <th>إلى</th>
                        <th>الحالة</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($promotions as $promo)
                        <tr>
                            <td class="strong">{{ $promo->name }}</td>
                            <td class="num"><span class="badge badge-turq">{{ number_format($promo->percent, 2) }}%</span></td>
                            <td>{{ $promo->scopeLabel() }}</td>
                            <td class="num">{{ $promo->start_date->format('Y-m-d') }}</td>
                            <td class="num">{{ $promo->end_date->format('Y-m-d') }}</td>
                            <td><span class="badge {{ $promo->statusBadge() }}">{{ $promo->statusLabel() }}</span></td>
                            <td>
                                @if(auth()->user()?->hasPermission('sales.manage'))
                                    <form method="POST" action="{{ route('pricing.promotions.toggle', $promo) }}" style="display:inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline">{{ $promo->is_active ? 'إيقاف' : 'تفعيل' }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('pricing.promotions.destroy', $promo) }}" style="display:inline" onsubmit="return confirm('حذف العرض «{{ $promo->name }}»؟')">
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
    <h2>عرض ترويجي جديد</h2>
    <form method="POST" action="{{ route('pricing.promotions.store') }}">
        @csrf
        <div class="form-row">
            <div class="form-group">
                <label for="name">اسم العرض *</label>
                <input type="text" id="name" name="name" class="form-control" value="{{ old('name') }}" required placeholder="مثال: خصم الصيف 10%">
            </div>
            <div class="form-group">
                <label for="percent">نسبة الخصم % *</label>
                <input type="number" step="0.01" min="0.01" max="100" id="percent" name="percent" class="form-control" value="{{ old('percent') }}" required>
            </div>
            <div class="form-group">
                <label for="product_id">المنتج (فارغ = كل المنتجات)</label>
                <select id="product_id" name="product_id" class="form-control">
                    <option value="">كل المنتجات</option>
                    @foreach($products as $product)
                        <option value="{{ $product->id }}" {{ (int) old('product_id') === (int) $product->id ? 'selected' : '' }}>{{ $product->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="start_date">تاريخ البداية *</label>
                <input type="date" id="start_date" name="start_date" class="form-control" value="{{ old('start_date', now()->format('Y-m-d')) }}" required>
            </div>
            <div class="form-group">
                <label for="end_date">تاريخ النهاية *</label>
                <input type="date" id="end_date" name="end_date" class="form-control" value="{{ old('end_date', now()->addDays(30)->format('Y-m-d')) }}" required>
            </div>
            <div class="form-group">
                <label for="is_active">الحالة</label>
                <select id="is_active" name="is_active" class="form-control">
                    <option value="1" selected>مفعَّل</option>
                    <option value="0">متوقف</option>
                </select>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">حفظ العرض</button>
    </form>
</div>
@endif
@endsection
