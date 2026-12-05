@extends('layouts.app')

@section('title', 'دليل الحسابات')

@section('content')
<div class="grid-kpi">
    @foreach(\App\Models\Account::TYPES as $type => $label)
        <div class="kpi">
            <span class="kpi-label">{{ $label }}</span>
            <span class="kpi-value">{{ number_format($totals[$type] ?? 0, 2) }} <small>ر.س</small></span>
        </div>
    @endforeach
</div>

<div class="card">
    <div class="card-head">
        <h2>دليل الحسابات</h2>
        <span class="muted">{{ $accounts->count() }} حسابًا</span>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>الكود</th>
                    <th>اسم الحساب</th>
                    <th>النوع</th>
                    <th>الحالة</th>
                    <th>الرصيد (ر.س)</th>
                </tr>
            </thead>
            <tbody>
                @forelse($accounts as $account)
                    <tr>
                        <td class="num">{{ $account->code }}</td>
                        <td class="strong">{{ $account->name }}</td>
                        <td><span class="badge badge-turq">{{ $account->typeLabel() }}</span></td>
                        <td>
                            @if($account->is_active)
                                <span class="badge badge-green">نشط</span>
                            @else
                                <span class="badge badge-gray">غير نشط</span>
                            @endif
                        </td>
                        <td class="num">{{ number_format($account->balance(), 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">لا توجد حسابات بعد.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <a href="{{ route('accounting.journals') }}" class="btn btn-primary">القيود اليومية</a>
    <a href="{{ route('accounting.trial-balance') }}" class="btn btn-outline">ميزان المراجعة</a>
    <a href="{{ route('accounting.profit-loss') }}" class="btn btn-outline">قائمة الدخل</a>
    <a href="{{ route('accounting.balance-sheet') }}" class="btn btn-outline">الميزانية العمومية</a>
</div>
@endsection
