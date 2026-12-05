<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use App\Services\NotificationService;
use Illuminate\Http\Request;

/**
 * مركز الإشعارات (v1.10): كل مستخدم يرى إشعاراته فقط
 * (صف لكل مستلِم؛ المدير مستلِم لكل الأنواع).
 * القراءة تحت auth فقط — بلا صلاحية جديدة، لأن النطاق
 * يُفرض من المستلِم نفسه.
 */
class NotificationsController extends Controller
{
    public function index(Request $request)
    {
        $type = $request->query('type', 'all');
        $status = $request->query('status', 'all');

        $query = auth()->user()->notifications()->orderByDesc('created_at');

        if (in_array($type, array_keys(Notification::TYPES), true)) {
            $query->where('type', $type);
        }

        if ($status === 'unread') {
            $query->whereNull('read_at');
        } elseif ($status === 'read') {
            $query->whereNotNull('read_at');
        }

        $notifications = $query->paginate(20)->withQueryString();
        $unreadCount = auth()->user()->notifications()->whereNull('read_at')->count();

        $countsByType = auth()->user()->notifications()
            ->selectRaw('type, COUNT(*) as c')->groupBy('type')->pluck('c', 'type');

        return view('notifications.index', compact(
            'notifications', 'type', 'status', 'unreadCount', 'countsByType'
        ));
    }

    /** فحص فوري من الواجهة (زر «فحص التنبيهات الآن»). */
    public function scan(NotificationService $service)
    {
        $counts = $service->scanAll();
        $total = array_sum($counts);

        return back()->with('success', 'تم فحص التنبيهات: '.$total.' إشعارًا جديدًا'
            .' (مخزون: '.$counts['low_stock']
            .'، فواتير: '.$counts['overdue_invoice']
            .'، رواتب: '.$counts['payroll_due']
            .'، أقساط: '.$counts['overdue_installment'].').');
    }

    /** تعليم إشعار واحد كمقروء. */
    public function markRead(Notification $notification)
    {
        $this->authorizeOwn($notification);
        $notification->markAsRead();

        return back()->with('success', 'تم تعليم الإشعار كمقروء.');
    }

    /** تعليم كل إشعارات المستخدم كمقروءة. */
    public function markAllRead()
    {
        auth()->user()->notifications()->whereNull('read_at')->update(['read_at' => now()]);

        return back()->with('success', 'تم تعليم كل الإشعارات كمقروءة.');
    }

    /** النقر على إشعار: يُعلَّم كمقروء ثم ينتقل للسجل المرتبط. */
    public function go(Notification $notification)
    {
        $this->authorizeOwn($notification);
        $notification->markAsRead();

        return redirect($notification->url ?: route('notifications.index'));
    }

    protected function authorizeOwn(Notification $notification): void
    {
        if ($notification->user_id !== auth()->id()) {
            abort(403);
        }
    }
}
