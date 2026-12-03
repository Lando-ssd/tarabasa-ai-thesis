<?php

namespace App\Notifications;

use App\Models\Notification as AppNotification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The email a teacher gets when the Administrator decides on the license (TeacherLicenseService). */
class LicenseDecision extends Notification
{
    public function __construct(private string $type, private string $text) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = match ($this->type) {
            AppNotification::TYPE_LICENSE_APPROVED => 'Your TaraBasa license is verified',
            AppNotification::TYPE_LICENSE_PHOTO => 'TaraBasa needs one more photo',
            default => 'About your TaraBasa license',
        };

        return (new MailMessage)
            ->subject($subject)
            ->greeting('Hello, '.$notifiable->first_name.'!')
            ->line($this->text)
            ->action('Open TaraBasa', route('login'));
    }
}
