@extends('layouts.app')

@section('title', 'سجل التدقيق')

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>سجل التدقيق</h2>
            <p class="sub">كل عمليات الإنشاء والتعديل والحذف على الفواتير والقيود والمنتجات والموظفين والرواتب — مع من قام بها ومتى.</p>
        </div>
    </div>

    <form method="GET" action="{{ route('audit.index') }}" class="filter-form">
        <div class="form-row">
            <div class="form-group">
                <label for="user_id">المستخدم</label>
                <select name="user_id" id="user_id" class="form-control">
                    <option value="">كل المستخدمين</option>
                    @foreach($users as $user)
                        <option value="{{ $user->id }}" {{ (string) ($filters['user_id'] ?? '') === (string) $user->id ? 'selected' : '' }}>{{ $user->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label for="action">الإجراء</label>
                <select name="action" id="action" class="form-control">
                    <option value="">كل الإجراءات</option>
                    @foreach(\App\Models\AuditLog::ACTIONS as $key => $label)
                        <option value="{{ $key }}" {{ ($filters['action'] ?? '') === $key ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label for="model_type">النموذج</label>
                <select name="model_type" id="model_type" class="form-control">
                    <option value="">كل النماذج</option>
                    @foreach(\App\Models\AuditLog::MODEL_LABELS as $class => $label)
                        <option value="{{ $class }}" {{ ($filters['model_type'] ?? '') === $class ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label for="date_from">من تاريخ</label>
                <input type="date" name="date_from" id="date_from" class="form-control" value="{{ $filters['date_from'] ?? '' }}">
            </div>
            <div class="form-group">
                <label for="date_to">إلى تاريخ</label>
                <input type="date" name="date_to" id="date_to" class="form-control" value="{{ $filters['date_to'] ?? '' }}">
            </div>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">تصفية</button>
            <a href="{{ route('audit.index') }}" class="btn">إعادة تعيين</a>
        </div>
    </form>
</div>

<div class="card">
    @if($logs->isEmpty())
        <p class="empty">لا توجد أحداث مطابقة للفلاتر الحالية.</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>التاريخ والوقت</th>
                        <th>المستخدم</th>
                        <th>الإجراء</th>
                        <th>النموذج</th>
                        <th>المعرّف</th>
                        <th>التفاصيل</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($logs as $log)
                        <tr>
                            <td class="num">{{ $log->created_at->format('Y-m-d H:i') }}</td>
                            <td>{{ $log->user?->name ?? 'النظام' }}</td>
                            <td>
                                <span class="badge {{ $log->action === 'created' ? 'badge-green' : ($log->action === 'updated' ? 'badge-blue' : 'badge-red') }}">{{ $log->actionLabel() }}</span>
                            </td>
                            <td>{{ $log->modelLabel() }}</td>
                            <td class="num">#{{ $log->model_id }}</td>
                            <td>
                                @php
                                    $summary = $log->new_values['name'] ?? $log->new_values['number'] ?? $log->old_values['name'] ?? $log->old_values['number'] ?? null;
                                @endphp
                                @if($summary)<div class="small strong">{{ $summary }}</div>@endif
                                @if($log->action === 'updated' && $log->new_values)
                                    <details class="audit-details">
                                        <summary>الحقول المتغيرة ({{ count($log->new_values) }})</summary>
                                        <ul class="audit-changes">
                                            @foreach($log->new_values as $key => $value)
                                                <li><strong>{{ $key }}:</strong> {{ is_scalar($log->old_values[$key] ?? null) ? ($log->old_values[$key] ?? '—') : '—' }} ← {{ is_scalar($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE) }}</li>
                                            @endforeach
                                        </ul>
                                    </details>
                                @elseif($log->action === 'created' && $log->new_values)
                                    <span class="muted small">سجل جديد</span>
                                @elseif($log->action === 'deleted')
                                    <span class="muted small">حُذف السجل</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="pager">
            @if($logs->onFirstPage())
                <span class="btn btn-sm" disabled>← السابق</span>
            @else
                <a href="{{ $logs->previousPageUrl() }}" class="btn btn-sm">← السابق</a>
            @endif
            <span class="muted small">صفحة {{ $logs->currentPage() }} من {{ $logs->lastPage() }} — {{ $logs->total() }} حدث</span>
            @if($logs->hasMorePages())
                <a href="{{ $logs->nextPageUrl() }}" class="btn btn-sm">التالي →</a>
            @else
                <span class="btn btn-sm" disabled>التالي →</span>
            @endif
        </div>
    @endif
</div>
@endsection
