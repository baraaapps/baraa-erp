@extends('layouts.app')

@section('title', 'الأصول الثابتة والإهلاك')

@section('content')
<div class="card">
    <div class="card-head">
        <h2>🏢 الأصول الثابتة والإهلاك</h2>
        @if(auth()->user()?->hasPermission('accounting.manage'))
            <a href="{{ route('assets.create') }}" class="btn btn-primary">+ تسجيل أصل جديد</a>
        @endif
    </div>

    <div class="grid-kpi">
        <div class="kpi">
            <div class="kpi-label">أصول قيد الاستخدام</div>
            <div class="kpi-value">{{ $totals['count'] }}</div>
        </div>
        <div class="kpi">
            <div class="kpi-label">إجمالي التكلفة (ر.س)</div>
            <div class="kpi-value">{{ number_format($totals['cost'], 2) }}</div>
        </div>
        <div class="kpi">
            <div class="kpi-label">مجمع الإهلاك (ر.س)</div>
            <div class="kpi-value">{{ number_format($totals['accumulated'], 2) }}</div>
        </div>
        <div class="kpi">
            <div class="kpi-label">صافي القيمة الدفترية (ر.س)</div>
            <div class="kpi-value">{{ number_format($totals['book'], 2) }}</div>
        </div>
        <div class="kpi">
            <div class="kpi-label">أصول مستبعدة</div>
            <div class="kpi-value">{{ $totals['disposed'] }}</div>
        </div>
    </div>

    @if(auth()->user()?->hasPermission('accounting.manage'))
    <form method="POST" action="{{ route('assets.depreciate') }}" class="filter-row" style="margin-top:18px">
        @csrf
        <div class="form-group">
            <label for="month">ترحيل الإهلاك الشهري</label>
            <input type="month" id="month" name="month" class="form-control" value="{{ now()->format('Y-m') }}" required>
        </div>
        <div class="form-group" style="align-self:end">
            <button type="submit" class="btn btn-primary">▶️ ترحيل إهلاك الشهر</button>
        </div>
        <p class="hint">قيد واحد متوازن لكل الأصول النشطة (مدين مصروف إهلاك 5050 / دائن مجمع الإهلاك 1059). إعادة ترحيل الشهر نفسه لا تكرّر القيد.</p>
    </form>
    @endif

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>الأصل</th>
                    <th>الفئة</th>
                    <th>تاريخ الشراء</th>
                    <th>التكلفة (ر.س)</th>
                    <th>العمر (شهر)</th>
                    <th>القسط الشهري (ر.س)</th>
                    <th>مجمع الإهلاك (ر.س)</th>
                    <th>القيمة الدفترية (ر.س)</th>
                    <th>الحالة</th>
                </tr>
            </thead>
            <tbody>
                @forelse($assets as $asset)
                    <tr>
                        <td><a href="{{ route('assets.show', $asset) }}">{{ $asset->name }}</a></td>
                        <td>{{ $asset->categoryLabel() }}</td>
                        <td class="num">{{ $asset->purchase_date->format('Y-m-d') }}</td>
                        <td class="num">{{ number_format($asset->purchase_cost, 2) }}</td>
                        <td class="num">{{ $asset->useful_life_months }}</td>
                        <td class="num">{{ number_format($asset->monthlyAmount(), 2) }}</td>
                        <td class="num">{{ number_format($asset->accumulatedDepreciation(), 2) }}</td>
                        <td class="num">{{ number_format($asset->bookValue(), 2) }}</td>
                        <td>
                            @if($asset->isDisposed())
                                <span class="badge badge-gray">مستبعد</span>
                            @else
                                <span class="badge badge-green">قيد الاستخدام</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9">لا توجد أصول مسجلة بعد.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="pager">
        {{ $assets->links() }}
    </div>
</div>
@endsection
