@extends('layouts.app')

@section('title', 'قوائم الأسعار')

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>قوائم الأسعار</h2>
            <p class="sub">أسعار خاصة لكل شريحة عملاء — تُسنَد القائمة للعميل فيُحاسَب بأسعارها تلقائيًا في الفواتير ونقاط البيع.</p>
        </div>
        @if(auth()->user()?->hasPermission('sales.manage'))
            <a href="{{ route('pricing.price-lists.create') }}" class="btn btn-primary">+ قائمة أسعار جديدة</a>
        @endif
    </div>

    @if($lists->isEmpty())
        <p class="empty">لا توجد قوائم أسعار بعد — أنشئ أول قائمة.</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>القائمة</th>
                        <th class="hide-sm">الوصف</th>
                        <th>المنتجات المُسعَّرة</th>
                        <th>العملاء المرتبطون</th>
                        <th>الحالة</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($lists as $list)
                        <tr>
                            <td class="strong"><a href="{{ route('pricing.price-lists.show', $list) }}">{{ $list->name }}</a></td>
                            <td class="hide-sm">{{ $list->description ?? '—' }}</td>
                            <td class="num">{{ $list->items_count }}</td>
                            <td class="num">{{ $list->customers_count }}</td>
                            <td>
                                @if($list->is_active)
                                    <span class="badge badge-green">نشطة</span>
                                @else
                                    <span class="badge badge-gray">متوقفة</span>
                                @endif
                            </td>
                            <td><a href="{{ route('pricing.price-lists.show', $list) }}" class="btn btn-sm">إدارة الأسعار</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
