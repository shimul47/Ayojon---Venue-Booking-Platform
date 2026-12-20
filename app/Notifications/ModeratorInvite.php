<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Password;

/** Email to a new moderator with a link to choose a password. */
class ModeratorInvite extends Notification
{
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $minutes = config('auth.passwords.users.expire');

        return (new MailMessage)
            ->subject('You are now a moderator of '.config('app.name'))
            ->greeting('Hello '.$notifiable->name.',')
            ->line('An admin made a moderator account for you with this email address. Choose a password to start.')
            ->action('Choose a password', route('password.reset', ['token' => Password::createToken($notifiable), 'email' => $notifiable->email]))
            ->line("The link works for $minutes minutes. After that, use \"Forgot password\" on the login page.");
    }
}
