<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * إشعار (v1.10): صف واحد لكل مستخدم مستلِم — فتكون حالة القراءة
 * خاصة بكل مستخدم، ويرى كل مستخدم إشعاراته فقط. المدير مستلِم لكل
 * الأنواع فيرى كل تنبيهات النظام. الإشعارات المولَّدة من الفحص
 * تُمنع من التكرار عبر (user_id, dedup_key).
 */
class Notification extends Model
{
    public const TYPES = [
        'low_stock' => 'مخزون منخفض',
        'overdue_invoice' => 'فاتورة متأخرة',
        'payroll_due' => 'رواتب مستحقة',
        'overdue_installment' => 'قسط متأخر',
    ];

    public const SEVERITIES = [
        'info' => 'معلومة',
        'warning' => 'تنبيه',
        'danger' => 'خطير',
    ];

    protected $fillable = [
        'user_id', 'type', 'title', 'message', 'severity',
        'related_type', 'related_id', 'url', 'dedup_key',
        'read_at', 'email_sent_at', 'email_recipients',
    ];

    protected $casts = [
        'read_at' => 'datetime',
        'email_sent_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isRead(): bool
    {
        return $this->read_at !== null;
    }

    public function markAsRead(): void
    {
        if (! $this->isRead()) {
            $this->update(['read_at' => now()]);
        }
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function severityLabel(): string
    {
        return self::SEVERITIES[$this->severity] ?? $this->severity;
    }

    public function severityBadge(): string
    {
        return match ($this->severity) {
            'danger' => 'badge-red',
            'warning' => 'badge-amber',
            default => 'badge-blue',
        };
    }

    public function emailRecipientsList(): array
    {
        if (! $this->email_recipients) {
            return [];
        }

        $decoded = json_decode($this->email_recipients, true);

        return is_array($decoded) ? $decoded : [];
    }
}
