<?php

namespace App\Providers;

use App\Services\NotificationService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /** Register any application services. */
    public function register(): void
    {
        //
    }

    /** Bootstrap any application services. */
    public function boot(): void
    {
        // جرس الإشعارات في الشريط العلوي (v1.10): عدد غير المقروءة
        // وأحدث 5 إشعارات للمستخدم الحالي فقط.
        View::composer('layouts.app', function ($view) {
            $user = auth()->user();
            $unread = 0;
            $latest = collect();

            if ($user && Schema::hasTable('notifications')) {
                $service = app(NotificationService::class);
                $unread = $service->unreadCount($user);
                $latest = $service->latestUnread($user, 5);
            }

            $view->with('bellUnread', $unread)->with('bellLatest', $latest);
        });
    }
}
