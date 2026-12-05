<?php

namespace App\Console\Commands;

use App\Services\NotificationService;
use Illuminate\Console\Command;

/**
 * فحص التنبيهات (v1.10): يولّد إشعارات من البيانات الحقيقية
 * (مخزون منخفض، فواتير متأخرة، رواتب مستحقة، أقساط متأخرة)
 * مع منع التكرار لنفس السجل والنوع والمستلِم.
 */
class ScanNotifications extends Command
{
    protected $signature = 'notifications:scan';

    protected $description = 'فحص البيانات وتوليد الإشعارات (مخزون منخفض، فواتير متأخرة، رواتب، أقساط)';

    public function handle(NotificationService $service): int
    {
        $counts = $service->scanAll();
        $total = array_sum($counts);

        foreach ($counts as $type => $count) {
            $this->info(\App\Models\Notification::TYPES[$type].': '.$count.' جديد');
        }

        $this->info('المجموع: '.$total.' إشعارًا جديدًا.');

        return self::SUCCESS;
    }
}
