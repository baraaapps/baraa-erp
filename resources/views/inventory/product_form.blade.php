@extends('layouts.app')

@section('title', $isEdit ? 'تعديل منتج' : 'إضافة منتج')

@section('content')
<div class="card">
    <h2>{{ $isEdit ? 'تعديل المنتج: '.$product->name : 'إضافة منتج جديد' }}</h2>
    <p class="sub">الحقول المميزة بعلامة * إلزامية. الأسعار بالريال السعودي.</p>

    <form method="POST" action="{{ $isEdit ? route('inventory.products.update', $product) : route('inventory.products.store') }}">
        @csrf
        @if($isEdit) @method('PUT') @endif

        <div class="form-row">
            <div class="form-group">
                <label for="sku">رمز المنتج (SKU)</label>
                <input type="text" id="sku" name="sku" class="form-control" value="{{ old('sku', $product->sku) }}" placeholder="يُنشأ تلقائياً إن ترك فارغاً">
            </div>
            <div class="form-group">
                <label for="name">اسم المنتج *</label>
                <input type="text" id="name" name="name" class="form-control" value="{{ old('name', $product->name) }}" required>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="category">الفئة</label>
                <input type="text" id="category" name="category" class="form-control" value="{{ old('category', $product->category) }}" placeholder="مثال: أجهزة">
            </div>
            <div class="form-group">
                <label for="unit">وحدة القياس</label>
                <input type="text" id="unit" name="unit" class="form-control" value="{{ old('unit', $product->unit) }}">
            </div>
        </div>

        <div class="form-group" style="margin-bottom:14px">
            <label for="description">الوصف</label>
            <textarea id="description" name="description" class="form-control" rows="3">{{ old('description', $product->description) }}</textarea>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="cost_price">سعر التكلفة (ر.س) *</label>
                <input type="number" step="0.01" min="0" id="cost_price" name="cost_price" class="form-control" value="{{ old('cost_price', $product->cost_price) }}" required>
            </div>
            <div class="form-group">
                <label for="sale_price">سعر البيع (ر.س) *</label>
                <input type="number" step="0.01" min="0" id="sale_price" name="sale_price" class="form-control" value="{{ old('sale_price', $product->sale_price) }}" required>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="vat_rate">نسبة ضريبة القيمة المضافة %</label>
                <input type="number" step="0.01" min="0" max="100" id="vat_rate" name="vat_rate" class="form-control" value="{{ old('vat_rate', $product->vat_rate) }}">
            </div>
            <div class="form-group">
                <label for="reorder_level">حد إعادة الطلب</label>
                <input type="number" min="0" id="reorder_level" name="reorder_level" class="form-control" value="{{ old('reorder_level', $product->reorder_level) }}">
                <div class="hint">يُعتبر المنتج منخفض المخزون عندما يصل مخزونه إلى هذا الحد أو أقل.</div>
            </div>
        </div>

        <div class="form-group" style="margin-bottom:18px">
            <label>
                <input type="checkbox" name="is_active" value="1" {{ old('is_active', $product->is_active) ? 'checked' : '' }}>
                منتج نشط
            </label>
        </div>

        <button type="submit" class="btn btn-primary">{{ $isEdit ? 'حفظ التعديلات' : 'إضافة المنتج' }}</button>
        <a href="{{ $isEdit ? route('inventory.products.show', $product) : route('inventory.products') }}" class="btn">إلغاء</a>
    </form>
</div>
@endsection
