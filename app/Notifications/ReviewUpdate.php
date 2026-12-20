<?php

namespace App\Notifications;

use App\Models\Review;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Email + in-app notification about a review.
 * Events: posted / kept / report_accepted (to the owner), replied / removed (to the customer).
 */
class ReviewUpdate extends Notification
{
    public function __construct(public Review $review, public string $event) {}

    public function via(User $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->subject())->greeting('Hello '.$notifiable->name.',');
        foreach ($this->lines() as $line) {
            $mail->line($line);
        }

        return $mail->action('See the review', $this->url());
    }

    public function toArray(User $notifiable): array
    {
        return ['review_id' => $this->review->id, 'event' => 'review_'.$this->event, 'message' => $this->lines()[0], 'url' => $this->url()];
    }

    private function url(): string
    {
        return in_array($this->event, ['replied', 'removed'], true)
            ? route('bookings.show', $this->review->booking)
            : route('owner.reviews.index');
    }

    private function subject(): string
    {
        $venue = $this->review->venue->name;

        return match ($this->event) {
            'posted' => "New review for $venue",
            'replied' => "$venue answered your review",
            'removed' => "Your review of $venue was removed",
            'kept', 'report_accepted' => "Your report about a review of $venue",
        };
    }

    /** @return string[] The first line is also the in-app message. */
    private function lines(): array
    {
        $r = $this->review;

        return match ($this->event) {
            'posted' => [
                "{$r->customer->name} gave {$r->venue->name} {$r->rating} of 5 stars.",
                '"'.Str::limit($r->comment, 300).'"',
                'You can post one public reply.',
            ],
            'replied' => [
                "{$r->venue->name} answered your review.",
                '"'.Str::limit($r->owner_reply, 300).'"',
            ],
            'removed' => [
                "Your review of {$r->venue->name} was removed.",
                "Reason: {$r->removal_reason}",
            ],
            'kept' => [
                "We checked the review of {$r->venue->name} you reported, and it stays.",
                'You can still answer it with a public reply.',
            ],
            'report_accepted' => ["We removed the review of {$r->venue->name} you reported."],
        };
    }
}
