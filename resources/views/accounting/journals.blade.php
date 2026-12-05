@extends('layouts.app')

@section('title', 'القيود اليومية')

@section('content')
<div class="card">
    <div class="card-head">
        <h2>القيود اليومية</h2>
        <span class="muted">{{ $entries->total() }} قيدًا</span>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>رقم القيد</th>
                    <th>التاريخ</th>
                    <th>البيان</th>
                    <th>المرجع</th>
                    <th>مدين (ر.س)</th>
                    <th>دائن (ر.س)</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($entries as $entry)
                    <tr>
                        <td class="num strong">{{ $entry->number }}</td>
                        <td class="num">{{ $entry->date->format('Y-m-d') }}</td>
                        <td>{{ $entry->description }}</td>
                        <td class="muted">{{ $entry->reference_type ?? '—' }}</td>
                        <td class="num">{{ number_format($entry->totalDebit(), 2) }}</td>
                        <td class="num">{{ number_format($entry->totalCredit(), 2) }}</td>
                        <td><a href="{{ route('accounting.journal.show', $entry) }}" class="btn btn-sm btn-outline">عرض</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">لا توجد قيود بعد.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $entries->links() }}
</div>
@endsection
