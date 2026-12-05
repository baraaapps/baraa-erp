@extends('layouts.app')

@section('title', 'أمر شراء جديد')

@section('content')
<div class="card">
    <div class="card-head">
        <h2>أمر شراء جديد</h2>
        <a href="{{ route('purchases.orders') }}" class="btn btn-outline">رجوع لأوامر الشراء</a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger">
            <ul>
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if($suppliers->isEmpty())
        <div class="alert alert-info">لا يوجد موردون بعد — <a href="{{ route('purchases.suppliers.create') }}">أضف مورداً أولاً</a>.</div>
    @endif

    <form method="POST" action="{{ route('purchases.orders.store') }}">
        @csrf
        <div class="form-row">
            <div class="form-group">
                <label for="supplier_id">المورد *</label>
                <select id="supplier_id" name="supplier_id" class="form-control" required>
                    <option value="">— اختر المورد —</option>
                    @foreach($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" {{ old('supplier_id') == $supplier->id ? 'selected' : '' }}>{{ $supplier->name }} — {{ $supplier->city ?? '' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label for="date">التاريخ *</label>
                <input type="date" id="date" name="date" class="form-control" value="{{ old('date', now()->format('Y-m-d')) }}" required>
            </div>
            <div class="form-group">
                <label for="expected_date">التاريخ المتوقع للاستلام</label>
                <input type="date" id="expected_date" name="expected_date" class="form-control" value="{{ old('expected_date') }}">
            </div>
        </div>

        <h3>البنود</h3>
        <div class="table-wrap">
            <table class="table" id="lines-table">
                <thead>
                    <tr><th>المنتج</th><th>الوصف *</th><th>الكمية *</th><th>سعر الوحدة (ر.س) *</th></tr>
                </thead>
                <tbody>
                @for($i = 0; $i < 4; $i++)
                    <tr>
                        <td>
                            @if($products->isNotEmpty())
                                <select name="product_id[]" class="form-control">
                                    <option value="">— بدون منتج —</option>
                                    @foreach($products as $product)
                                        <option value="{{ $product->id }}">{{ $product->name }} — {{ number_format($product->cost_price, 2) }} ر.س</option>
                                    @endforeach
                                </select>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                        <td><input type="text" name="description[]" class="form-control" value="{{ old('description.'.$i) }}"></td>
                        <td><input type="number" name="quantity[]" class="form-control" min="1" step="1" value="{{ old('quantity.'.$i) }}"></td>
                        <td><input type="number" name="unit_price[]" class="form-control" min="0" step="0.01" value="{{ old('unit_price.'.$i) }}"></td>
                    </tr>
                @endfor
                </tbody>
            </table>
        </div>
        <p><button type="button" class="btn btn-outline btn-sm" onclick="addLine()">+ إضافة بند</button></p>

        <div class="form-group">
            <label for="notes">ملاحظات</label>
            <textarea id="notes" name="notes" class="form-control" rows="2">{{ old('notes') }}</textarea>
        </div>

        <button type="submit" class="btn btn-primary">حفظ أمر الشراء</button>
    </form>
</div>

<script>
function addLine() {
    var tbody = document.querySelector('#lines-table tbody');
    var row = tbody.rows[0].cloneNode(true);
    row.querySelectorAll('input, select').forEach(function (el) { el.value = ''; });
    tbody.appendChild(row);
}
</script>
@endsection
