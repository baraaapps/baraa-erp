@extends('layouts.app')

@section('title', 'القيد ' . $entry->number)

@section('content')
<div class="card">
    <div class="card-head">
        <h2>القيد {{ $entry->number }}</h2>
        <span class="badge badge-turq">{{ $entry->date->format('Y-m-d') }}</span>
    </div>
    <p><strong>البيان:</strong> {{ $entry->description }}</p>
    @if($entry->reference_type)
        <p class="muted">المرجع: {{ $entry->reference_type }} #{{ $entry->reference_id }}</p>
    @endif
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>الحساب</th>
                    <th>البيان</th>
                    <th>مدين (ر.س)</th>
                    <th>دائن (ر.س)</th>
                </tr>
            </thead>
            <tbody>
                @foreach($entry->lines as $line)
                    <tr>
                        <td>{{ $line->account->code }} — {{ $line->account->name }}</td>
                        <td class="muted">{{ $line->description ?? '—' }}</td>
                        <td class="num">{{ number_format($line->debit, 2) }}</td>
                        <td class="num">{{ number_format($line->credit, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="2">الإجمالي</th>
                    <th class="num">{{ number_format($entry->totalDebit(), 2) }}</th>
                    <th class="num">{{ number_format($entry->totalCredit(), 2) }}</th>
                </tr>
            </tfoot>
        </table>
    </div>
    <a href="{{ route('accounting.journals') }}" class="btn btn-outline">رجوع إلى القيود</a>
</div>
@endsection
