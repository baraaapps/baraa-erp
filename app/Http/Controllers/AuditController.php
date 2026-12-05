<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * سجل التدقيق: عرض أحداث الإنشاء/التعديل/الحذف مع فلاتر
 * (المستخدم، الإجراء، نوع النموذج، التاريخ).
 */
class AuditController extends Controller
{
    public function index(Request $request)
    {
        $query = AuditLog::with('user')->orderByDesc('created_at');

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->integer('user_id'));
        }

        if ($request->filled('action') && array_key_exists((string) $request->input('action'), AuditLog::ACTIONS)) {
            $query->where('action', $request->input('action'));
        }

        if ($request->filled('model_type') && array_key_exists((string) $request->input('model_type'), AuditLog::MODEL_LABELS)) {
            $query->where('model_type', $request->input('model_type'));
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date('date_to'));
        }

        return view('audit.index', [
            'logs' => $query->paginate(25)->withQueryString(),
            'users' => User::orderBy('name')->get(['id', 'name']),
            'filters' => $request->only(['user_id', 'action', 'model_type', 'date_from', 'date_to']),
        ]);
    }
}
