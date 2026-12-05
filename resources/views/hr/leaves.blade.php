@extends('layouts.app')

@section('title', 'الإجازات')

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>الإجازات</h2>
            <p class="sub">طلبات الإجازات — {{ $leaves->count() }} طلب</p>
        </div>
        <a href="{{ route('hr.leaves.create') }}" class="btn btn-primary">+ طلب إجازة</a>
    </div>

    @if($leaves->isEmpty())
        <p class="empty">لا توجد طلبات إجازات بعد.</p>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>الموظف</th>
                    <th>النوع</th>
                    <th>من</th>
                    <th>إلى</th>
                    <th>الأيام</th>
                    <th>السبب</th>
                    <th>الحالة</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach($leaves as $leave)
                <tr>
                    <td>{{ $leave->employee->name }}</td>
                    <td>{{ ['annual' => 'سنوية', 'sick' => 'مرضية', 'emergency' => 'طارئة', 'unpaid' => 'بدون أجر'][$leave->type] ?? $leave->type }}</td>
                    <td class="num">{{ $leave->start_date->format('Y-m-d') }}</td>
                    <td class="num">{{ $leave->end_date->format('Y-m-d') }}</td>
                    <td class="num">{{ $leave->days }}</td>
                    <td>{{ $leave->reason ?? '—' }}</td>
                    <td>
                        @if($leave->status === 'approved')<span class="badge badge-green">معتمدة</span>
                        @elseif($leave->status === 'rejected')<span class="badge badge-red">مرفوضة</span>
                        @else<span class="badge badge-amber">قيد الانتظار</span>@endif
                    </td>
                    <td style="white-space:nowrap">
                        @if($leave->status === 'pending')
                            <form method="POST" action="{{ route('hr.leaves.approve', $leave) }}" style="display:inline">
                                @csrf
                                <button type="submit" class="btn btn-primary btn-sm">اعتماد</button>
                            </form>
                            <form method="POST" action="{{ route('hr.leaves.reject', $leave) }}" style="display:inline">
                                @csrf
                                <button type="submit" class="btn btn-danger btn-sm">رفض</button>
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
@endsection
