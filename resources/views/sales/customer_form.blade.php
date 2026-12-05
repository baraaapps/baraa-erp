@extends('layouts.app')

@section('title', 'عميل جديد')

@section('content')
<div class="card">
    <h2>عميل جديد</h2>
    <p class="sub">أدخل بيانات العميل — الاسم فقط إلزامي.</p>

    <form method="POST" action="{{ route('sales.customers.store') }}">
        @csrf
        <div class="form-row">
            <div class="form-group">
                <label for="name">اسم العميل *</label>
                <input type="text" id="name" name="name" class="form-control" value="{{ old('name') }}" required placeholder="مثال: شركة النور للتجارة">
            </div>
            <div class="form-group">
                <label for="phone">الهاتف</label>
                <input type="text" id="phone" name="phone" class="form-control num" value="{{ old('phone') }}" placeholder="05xxxxxxxx">
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="email">البريد الإلكتروني</label>
                <input type="email" id="email" name="email" class="form-control" value="{{ old('email') }}" placeholder="info@example.com">
            </div>
            <div class="form-group">
                <label for="city">المدينة</label>
                <input type="text" id="city" name="city" class="form-control" value="{{ old('city') }}" placeholder="الرياض">
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="vat_number">الرقم الضريبي</label>
                <input type="text" id="vat_number" name="vat_number" class="form-control num" value="{{ old('vat_number') }}" placeholder="300000000000003">
            </div>
            <div class="form-group">
                <label for="price_list_id">قائمة الأسعار (اختياري)</label>
                <select id="price_list_id" name="price_list_id" class="form-control">
                    <option value="">السعر القياسي</option>
                    @foreach($priceLists as $list)
                        <option value="{{ $list->id }}" {{ (int) old('price_list_id') === (int) $list->id ? 'selected' : '' }}>{{ $list->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label for="is_active">الحالة</label>
                <select id="is_active" name="is_active" class="form-control">
                    <option value="1" selected>نشط</option>
                    <option value="0">غير نشط</option>
                </select>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">حفظ العميل</button>
        <a href="{{ route('sales.customers') }}" class="btn">إلغاء</a>
    </form>
</div>
@endsection
