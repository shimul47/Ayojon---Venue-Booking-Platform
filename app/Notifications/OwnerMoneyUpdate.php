<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Email + in-app notification for an owner about payouts and commission. */
class OwnerMoneyUpdate extends Notification
{
    /** @param  string[]  $lines  the first line is also the in-app message */
    public function __construct(public string $subject, public array $lines) {}

    public function via(User $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->subject)->greeting('Hello '.$notifiable->name.',');
        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        return $mail->action('Payouts and commission', route('owner.money.index'));
    }

    public function toArray(User $notifiable): array
    {
        return ['event' => 'money', 'message' => $this->lines[0], 'url' => route('owner.money.index')];
    }
}
