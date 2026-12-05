@extends('layouts.app')

@section('title', 'قواعد الخصم')

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>قواعد الخصم التلقائية</h2>
            <p class="sub">تُطبَّق القواعد تلقائيًا على سطور الفواتير ونقاط البيع — ويُطبَّق على السطر الواحد خصم واحد فقط: الأعلى نسبةً بين المنطبقين، ولا تُجمَّع الخصومات أبدًا. عند تساوي النسبة يُفضَّل العرض الترويجي، ثم شريحة الكمية، ثم خصم العميل/القائمة، ثم الخصم اليدوي.</p>
        </div>
    </div>

    @if($rules->isEmpty())
        <p class="empty">لا توجد قواعد خصم بعد — أنشئ أول قاعدة من النموذج بالأسفل.</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>القاعدة</th>
                        <th>النوع</th>
                        <th>النطاق</th>
                        <th>النسبة</th>
                        <th>الحالة</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rules as $rule)
                        <tr>
                            <td class="strong">{{ $rule->name }}</td>
                            <td>{{ $rule->typeLabel() }}</td>
                            <td>{{ $rule->scopeLabel() }}</td>
                            <td class="num"><span class="badge badge-turq">{{ number_format($rule->percent, 2) }}%</span></td>
                            <td>
                                @if($rule->is_active)
                                    <span class="badge badge-green">نشطة</span>
                                @else
                                    <span class="badge badge-gray">متوقفة</span>
                                @endif
                            </td>
                            <td>
                                @if(auth()->user()?->hasPermission('sales.manage'))
                                    <form method="POST" action="{{ route('pricing.discount-rules.destroy', $rule) }}" style="display:inline" onsubmit="return confirm('حذف قاعدة الخصم «{{ $rule->name }}»؟')">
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
    <h2>قاعدة خصم جديدة</h2>
    <form method="POST" action="{{ route('pricing.discount-rules.store') }}">
        @csrf
        <div class="form-row">
            <div class="form-group">
                <label for="name">اسم القاعدة *</label>
                <input type="text" id="name" name="name" class="form-control" value="{{ old('name') }}" required placeholder="مثال: خصم 5% لشركة النور">
            </div>
            <div class="form-group">
                <label for="type">نوع القاعدة *</label>
                <select id="type" name="type" class="form-control" required>
                    <option value="customer_percent" {{ old('type') === 'customer_percent' ? 'selected' : '' }}>خصم نسبة لعميل</option>
                    <option value="price_list_percent" {{ old('type') === 'price_list_percent' ? 'selected' : '' }}>خصم نسبة لقائمة أسعار</option>
                    <option value="quantity_tier" {{ old('type') === 'quantity_tier' ? 'selected' : '' }}>خصم شريحة كمية</option>
                </select>
            </div>
            <div class="form-group">
                <label for="percent">نسبة الخصم % *</label>
                <input type="number" step="0.01" min="0.01" max="100" id="percent" name="percent" class="form-control" value="{{ old('percent') }}" required>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group" id="field-customer">
                <label for="customer_id">العميل</label>
                <select id="customer_id" name="customer_id" class="form-control">
                    <option value="">— اختر العميل —</option>
                    @foreach($customers as $customer)
                        <option value="{{ $customer->id }}" {{ (int) old('customer_id') === (int) $customer->id ? 'selected' : '' }}>{{ $customer->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group" id="field-pricelist" style="display:none">
                <label for="price_list_id">قائمة الأسعار</label>
                <select id="price_list_id" name="price_list_id" class="form-control">
                    <option value="">— اختر القائمة —</option>
                    @foreach($lists as $list)
                        <option value="{{ $list->id }}" {{ (int) old('price_list_id') === (int) $list->id ? 'selected' : '' }}>{{ $list->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group" id="field-product" style="display:none">
                <label for="product_id">المنتج (فارغ = كل المنتجات)</label>
                <select id="product_id" name="product_id" class="form-control">
                    <option value="">كل المنتجات</option>
                    @foreach($products as $product)
                        <option value="{{ $product->id }}" {{ (int) old('product_id') === (int) $product->id ? 'selected' : '' }}>{{ $product->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group" id="field-qty" style="display:none">
                <label for="min_quantity">الحد الأدنى للكمية *</label>
                <input type="number" min="2" id="min_quantity" name="min_quantity" class="form-control" value="{{ old('min_quantity') }}">
            </div>
            <div class="form-group">
                <label for="is_active">الحالة</label>
                <select id="is_active" name="is_active" class="form-control">
                    <option value="1" selected>نشطة</option>
                    <option value="0">متوقفة</option>
                </select>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">حفظ القاعدة</button>
    </form>
</div>
<script>
(function () {
    var type = document.getElementById('type');
    function sync() {
        var v = type.value;
        document.getElementById('field-customer').style.display = v === 'customer_percent' ? '' : 'none';
        document.getElementById('field-pricelist').style.display = v === 'price_list_percent' ? '' : 'none';
        document.getElementById('field-product').style.display = v === 'quantity_tier' ? '' : 'none';
        document.getElementById('field-qty').style.display = v === 'quantity_tier' ? '' : 'none';
    }
    type.addEventListener('change', sync);
    sync();
})();
</script>
@endif
@endsection
