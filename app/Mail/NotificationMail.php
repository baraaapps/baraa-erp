<?php

namespace App\Mail;

use App\Models\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * بريد الإشعار (v1.10): نفس عنوان الإشعار داخل التطبيق ونصه، بلا أرقام
 * مختلقة. في هذه البيئة يعمل بريد Laravel على مشغّل log — يُسجَّل البريد
 * في السجل ولا يُرسَل فعليًا إلى صندوق وارد، وهذا موثَّق في الواجهة
 * وفي README ولا يُدَّعى خلافه.
 */
class NotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Notification $notification)
    {
    }

    public function envelope(): \Illuminate\Mail\Mailables\Envelope
    {
        return new \Illuminate\Mail\Mailables\Envelope(
            subject: '[براعة ERP] '.$this->notification->title,
        );
    }

    public function content(): \Illuminate\Mail\Mailables\Content
    {
        return new \Illuminate\Mail\Mailables\Content(
            html: 'emails.notification',
            with: ['notification' => $this->notification],
        );
    }
}
