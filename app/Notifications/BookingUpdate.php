<?php

namespace App\Notifications;

use App\Enums\ExpiryReason;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Refund;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email + in-app notification for a booking event.
 * Events: requested (to owner), approved / rejected (to customer), cancelled (to owner, and to the customer when
 * an admin cancelled), refunded (to customer), confirmed / expired (to both).
 */
class BookingUpdate extends Notification
{
    public function __construct(public Booking $booking, public string $event, public ?Refund $refund = null) {}

    public function via(User $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->subject($notifiable))
            ->greeting('Hello '.$notifiable->name.',');

        foreach ($this->lines($notifiable) as $line) {
            $mail->line($line);
        }

        return $mail->action('View booking '.$this->booking->booking_code, $this->url($notifiable));
    }

    public function toArray(User $notifiable): array
    {
        return [
            'booking_id' => $this->booking->id,
            'booking_code' => $this->booking->booking_code,
            'event' => $this->event,
            'message' => $this->lines($notifiable)[0],
            'url' => $this->url($notifiable),
        ];
    }

    private function isOwner(User $notifiable): bool
    {
        return $notifiable->id !== $this->booking->user_id;
    }

    private function url(User $notifiable): string
    {
        return $this->isOwner($notifiable)
            ? route('owner.bookings.show', $this->booking)
            : route('bookings.show', $this->booking);
    }

    private function subject(User $notifiable): string
    {
        $code = $this->booking->booking_code;

        return match ($this->event) {
            'requested' => "New booking request $code",
            'approved' => "Request $code approved – pay to confirm",
            'rejected' => "Request $code was not accepted",
            'confirmed' => "Booking $code is confirmed",
            'cancelled' => ($this->booking->confirmed_at ? 'Booking' : 'Request')." $code was cancelled",
            'refunded' => "Refund for $code",
            'expired' => "Request $code expired",
            default => "Update on booking $code",
        };
    }

    /** @return string[] The first line is also the in-app message. */
    private function lines(User $notifiable): array
    {
        $b = $this->booking;
        $space = $b->space->name.' at '.$b->venue->name;
        $when = $b->whenLabel();

        return match ($this->event) {
            'requested' => [
                "{$b->customer->name} requested $space on $when for {$b->guest_count} guests.",
                'Total '.taka($b->total_price).', down payment '.taka($b->down_payment_amount).($b->commissionWithheld() > 0 ? ', of which you receive '.taka($b->owner_payout_amount).' after our '.taka($b->commissionWithheld()).' commission' : '').'.',
                'Please approve or reject it by '.$b->respond_by->format('j M, g:i A').', or it expires.',
            ],
            'approved' => [
                "Good news: {$b->venue->name} approved your request for $space on $when.",
                'Pay the down payment of '.taka($b->amount_paid_online).' by '.$b->pay_by->format('j M, g:i A').' to confirm the booking.',
            ],
            'rejected' => [
                "{$b->venue->name} could not accept your request for $space on $when.",
                'Reason: '.$b->rejection_reason,
                'The date is free again. You can look for another venue.',
            ],
            'confirmed' => $this->isOwner($notifiable)
                ? [
                    "{$b->customer->name} paid the down payment. The booking for $space on $when is confirmed.",
                    'The customer pays the rest, '.taka($b->balance_due_at_venue).', at the venue.',
                    'You receive '.taka($b->owner_payout_amount).' from '.config('app.name').' after the event'.($b->commissionWithheld() > 0 ? ': the down payment less our '.taka($b->commissionWithheld()).' commission.' : '.'),
                ]
                : [
                    "Your booking for $space on $when is confirmed.",
                    'You paid '.taka($b->amount_paid_online).' online. Pay the rest, '.taka($b->balance_due_at_venue).', at the venue.',
                ],
            'cancelled' => $this->isOwner($notifiable)
                ? [
                    ($b->cancelled_by === $b->user_id ? $b->customer->name : config('app.name')).' cancelled the '.($b->confirmed_at ? 'booking' : 'request')." for $space on $when.",
                    'The date is free again.'.($b->payout?->isOpen() ? ' You still receive '.taka($b->payout->amount).' of the down payment, with no commission taken.' : ''),
                ]
                : [
                    config('app.name')." had to cancel your booking for $space on $when.",
                    'Reason: '.($b->cancellation_reason ?? 'not given').'.',
                    $b->payments()->where('status', PaymentStatus::Completed)->exists() ? 'What you paid online goes back to your card.' : 'You paid nothing online.',
                ],
            'refunded' => [
                'We sent '.taka($this->refund->amount).' back to your card for '.$b->booking_code.'.',
                $this->refund->reason.'.',
                'Your bank usually shows it within 5 to 10 days.',
            ],
            'expired' => $this->isOwner($notifiable)
                ? [
                    "The request for $space on $when expired.",
                    $b->expiry_reason === ExpiryReason::OwnerNoResponse
                        ? 'It was not answered within the time limit. The date is free again.'
                        : 'The customer did not pay the down payment in time. The date is free again.',
                ]
                : [
                    "Your request for $space on $when expired.",
                    $b->expiry_reason?->label().'. You can send a new request.',
                ],
            default => ["Booking {$b->booking_code} was updated."],
        };
    }
}
