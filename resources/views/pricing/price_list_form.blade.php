@extends('layouts.app')

@section('title', 'قائمة أسعار جديدة')

@section('content')
<div class="card">
    <h2>قائمة أسعار جديدة</h2>
    <p class="sub">بعد الإنشاء أضف أسعار المنتجات من صفحة القائمة، ثم أسندها للعملاء من صفحة العملاء.</p>

    <form method="POST" action="{{ route('pricing.price-lists.store') }}">
        @csrf
        <div class="form-row">
            <div class="form-group">
                <label for="name">اسم القائمة *</label>
                <input type="text" id="name" name="name" class="form-control" value="{{ old('name') }}" required placeholder="مثال: أسعار الجملة">
            </div>
            <div class="form-group">
                <label for="is_active">الحالة</label>
                <select id="is_active" name="is_active" class="form-control">
                    <option value="1" selected>نشطة</option>
                    <option value="0">متوقفة</option>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label for="description">الوصف</label>
            <input type="text" id="description" name="description" class="form-control" value="{{ old('description') }}" placeholder="وصف اختياري للقائمة">
        </div>
        <button type="submit" class="btn btn-primary">حفظ القائمة</button>
        <a href="{{ route('pricing.price-lists') }}" class="btn">إلغاء</a>
    </form>
</div>
@endsection
