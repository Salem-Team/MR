<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VerifyEmailNotification extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct()
    {
        //
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $name = branding()->displayName();

        return (new MailMessage)
            ->subject('تأكيد البريد الإلكتروني — '.$name)
            ->greeting('مرحباً،')
            ->line('يرجى تأكيد عنوان بريدك الإلكتروني للمتابعة في '.$name.'.')
            ->action('تأكيد البريد الإلكتروني', url('/'))
            ->line('إذا لم تطلب إنشاء هذا الحساب، يمكنك تجاهل الرسالة.');
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            //
        ];
    }
}
