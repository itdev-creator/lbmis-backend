<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a customer their LBMIS login and gives them a link to set their password.
 */
class CustomerWelcome extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $token) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $url = route('password.reset', ['token' => $this->token, 'email' => $notifiable->email]);
        $hours = (int) round(((int) config('auth.passwords.users.expire', 60)) / 60);

        return (new MailMessage)
            ->subject(__('Your LBMIS login'))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line(__('An LBMIS account has been created for you. You can update your details and your companies, follow your outlets\' openings, upload documents and manage your plan there.'))
            ->line(__('Login: :email', ['email' => $notifiable->email]))
            ->action(__('Set your password'), $url)
            ->line(__('This link works for :hours hours. After that, use "Forgot password" on the login page.', ['hours' => max($hours, 1)]))
            ->salutation(__('LaundryBar support'));
    }
}
