@extends('layouts.app')

@section('title', 'الحضور')

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>الحضور والانصراف</h2>
            <p class="sub">تسجيل حضور الموظفين ليوم محدد</p>
        </div>
        <form method="GET" action="{{ route('hr.attendance') }}" style="display:flex; gap:8px; align-items:center">
            <input type="date" name="date" class="form-control" value="{{ $date }}" style="width:auto">
            <button type="submit" class="btn btn-outline">عرض</button>
        </form>
    </div>

    @if($employees->isEmpty())
        <p class="empty">لا يوجد موظفون نشطون بعد.</p>
    @else
    <form method="POST" action="{{ route('hr.attendance.store') }}">
        @csrf
        <input type="hidden" name="date" value="{{ $date }}">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>الموظف</th>
                        <th>الحالة</th>
                        <th>وقت الحضور</th>
                        <th>وقت الانصراف</th>
                        <th>ملاحظات</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($employees as $employee)
                    @php $record = $records->get($employee->id); @endphp
                    <tr>
                        <td>{{ $employee->name }} <span class="muted small">({{ $employee->employee_no }})</span></td>
                        <td>
                            <select name="status[{{ $employee->id }}]" class="form-control" style="width:auto; min-width:130px">
                                <option value="present" {{ ($record?->status ?? 'present') === 'present' ? 'selected' : '' }}>حاضر</option>
                                <option value="late" {{ ($record?->status ?? '') === 'late' ? 'selected' : '' }}>متأخر</option>
                                <option value="absent" {{ ($record?->status ?? '') === 'absent' ? 'selected' : '' }}>غائب</option>
                                <option value="leave" {{ ($record?->status ?? '') === 'leave' ? 'selected' : '' }}>إجازة</option>
                            </select>
                        </td>
                        <td><input type="time" name="check_in[{{ $employee->id }}]" class="form-control" style="width:auto" value="{{ $record?->check_in ? substr($record->check_in, 0, 5) : '' }}"></td>
                        <td><input type="time" name="check_out[{{ $employee->id }}]" class="form-control" style="width:auto" value="{{ $record?->check_out ? substr($record->check_out, 0, 5) : '' }}"></td>
                        <td><input type="text" name="notes[{{ $employee->id }}]" class="form-control" value="{{ $record?->notes ?? '' }}"></td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <button type="submit" class="btn btn-primary mt">حفظ الحضور — {{ $date }}</button>
    </form>
    @endif
</div>
@endsection
