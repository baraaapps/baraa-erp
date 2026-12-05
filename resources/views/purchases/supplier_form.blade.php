@extends('layouts.app')

@section('title', 'إضافة مورد')

@section('content')
<div class="card">
    <div class="card-head">
        <h2>إضافة مورد جديد</h2>
        <a href="{{ route('purchases.suppliers') }}" class="btn btn-outline">رجوع للموردين</a>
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

    <form method="POST" action="{{ route('purchases.suppliers.store') }}">
        @csrf
        <div class="form-row">
            <div class="form-group">
                <label for="name">اسم المورد *</label>
                <input type="text" id="name" name="name" class="form-control" value="{{ old('name') }}" required>
            </div>
            <div class="form-group">
                <label for="phone">الجوال</label>
                <input type="text" id="phone" name="phone" class="form-control" value="{{ old('phone') }}" dir="ltr">
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="email">البريد الإلكتروني</label>
                <input type="email" id="email" name="email" class="form-control" value="{{ old('email') }}" dir="ltr">
            </div>
            <div class="form-group">
                <label for="city">المدينة</label>
                <input type="text" id="city" name="city" class="form-control" value="{{ old('city') }}">
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="vat_number">الرقم الضريبي</label>
                <input type="text" id="vat_number" name="vat_number" class="form-control" value="{{ old('vat_number') }}" dir="ltr">
            </div>
            <div class="form-group">
                <label>&nbsp;</label>
                <label><input type="checkbox" name="is_active" value="1" {{ old('is_active', true) ? 'checked' : '' }}> مورد نشط</label>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">حفظ المورد</button>
    </form>
</div>
@endsection
