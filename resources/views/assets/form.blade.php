@extends('layouts.app')

@section('title', 'تسجيل أصل ثابت')

@section('content')
<div class="card">
    <h2>تسجيل أصل ثابت جديد</h2>
    <p class="sub">يُرحَّل قيد الشراء تلقائيًا (مدين حساب الأصل حسب الفئة / دائن الصندوق أو البنك). الإهلاك بالقسط الثابت: (التكلفة − القيمة المتبقية) ÷ العمر بالأشهر.</p>

    @if($errors->any())
        <div class="alert alert-danger">
            @foreach($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('assets.store') }}">
        @csrf

        <div class="form-row">
            <div class="form-group">
                <label for="name">اسم الأصل *</label>
                <input type="text" id="name" name="name" class="form-control" value="{{ old('name') }}" placeholder="مثال: سيارة تويوتا هايلكس 2026" required>
            </div>
            <div class="form-group">
                <label for="category">الفئة *</label>
                <select id="category" name="category" class="form-control" required>
                    @foreach(\App\Models\FixedAsset::CATEGORIES as $key => $label)
                        <option value="{{ $key }}" {{ old('category') === $key ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
                <p class="hint">تحدّد الفئة حساب الأصل: مركبات 1051، معدات 1050، أجهزة حاسوب 1052، أثاث 1053.</p>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="purchase_date">تاريخ الشراء *</label>
                <input type="date" id="purchase_date" name="purchase_date" class="form-control" value="{{ old('purchase_date', now()->format('Y-m-d')) }}" required>
            </div>
            <div class="form-group">
                <label for="location">الموقع</label>
                <input type="text" id="location" name="location" class="form-control" value="{{ old('location') }}" placeholder="مثال: الرياض — المكتب الرئيسي">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="purchase_cost">تكلفة الشراء (ر.س) *</label>
                <input type="number" step="0.01" min="0.01" id="purchase_cost" name="purchase_cost" class="form-control" value="{{ old('purchase_cost') }}" required>
            </div>
            <div class="form-group">
                <label for="residual_value">القيمة المتبقية (ر.س)</label>
                <input type="number" step="0.01" min="0" id="residual_value" name="residual_value" class="form-control" value="{{ old('residual_value', 0) }}">
                <p class="hint">القيمة المتوقعة عند نهاية العمر الإنتاجي (صفر إن لم تكن هناك قيمة).</p>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="useful_life_years">العمر الإنتاجي (بالسنوات)</label>
                <input type="number" step="0.25" min="0.25" id="useful_life_years" name="useful_life_years" class="form-control" value="{{ old('useful_life_years', 5) }}" placeholder="مثال: 5">
            </div>
            <div class="form-group">
                <label for="useful_life_months">أو بالأشهر</label>
                <input type="number" min="1" id="useful_life_months" name="useful_life_months" class="form-control" value="{{ old('useful_life_months') }}" placeholder="مثال: 60">
                <p class="hint">أدخل السنوات أو الأشهر — إن أُدخلت السنوات تُستخدم هي.</p>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="payment_method">طريقة الدفع *</label>
                <select id="payment_method" name="payment_method" class="form-control" required>
                    <option value="cash" {{ old('payment_method') === 'cash' ? 'selected' : '' }}>نقدًا — الصندوق (1010)</option>
                    <option value="bank" {{ old('payment_method') === 'bank' ? 'selected' : '' }}>بنك — الراجحي (1020)</option>
                </select>
            </div>
        </div>

        <div style="display:flex; gap:10px">
            <button type="submit" class="btn btn-primary">حفظ الأصل وترحيل قيد الشراء</button>
            <a href="{{ route('assets.index') }}" class="btn btn-outline">إلغاء</a>
        </div>
    </form>
</div>
@endsection
