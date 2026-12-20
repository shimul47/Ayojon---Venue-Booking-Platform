<?php

namespace App\Models;

use App\Enums\PayoutStatus;
use App\Notifications\OwnerMoneyUpdate;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Money we owe an owner for one booking: the down payment less the commission we keep (older bookings: all of it),
 * or after a late cancellation what the customer doesn't get back. Ready only after the event.
 */
#[Fillable(['owner_id', 'amount', 'release_on'])]
class Payout extends Model
{
    protected $attributes = ['status' => 'on_hold'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => PayoutStatus::class,
            'release_on' => 'date',
            'paid_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id')->withTrashed();
    }

    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by')->withTrashed();
    }

    /** When a booking is confirmed. */
    public static function createFor(Booking $booking): void
    {
        if ((float) $booking->owner_payout_amount > 0) {
            $booking->payout()->firstOrCreate([], [
                'owner_id' => $booking->venue->owner_id,
                'amount' => $booking->owner_payout_amount,
                'release_on' => Settings::payoutReleaseDate($booking->booking_date),
            ]);
        }
    }

    /**
     * The paid booking was cancelled: the owner gets what the customer doesn't get back, and no commission is taken
     * because no event takes place. Never more than before plus the commission we would have kept.
     */
    public static function afterCancelling(Booking $booking, int $kept): void
    {
        $locked = static::where('booking_id', $booking->id)->lockForUpdate()->first();
        if (! $locked) {
            // The commission was the whole down payment, so there was nothing to pay out until now.
            if ($kept > 0 && $booking->confirmed_at) {
                $payout = $booking->payout()->make(['owner_id' => $booking->venue->owner_id, 'amount' => from_paisa(min($kept, to_paisa($booking->down_payment_amount))),
                    'release_on' => Settings::payoutReleaseDate($booking->booking_date)]);
                $payout->forceFill(['note' => 'The booking was cancelled'])->save();
            }

            return;
        }
        if ($locked->status === PayoutStatus::Cancelled) {
            return; // an admin cancelled it, with a reason
        }
        $locked->reduceTo(min($kept, to_paisa($locked->amount) + to_paisa($booking->commissionWithheld())));
    }

    private function reduceTo(int $paisa): void
    {
        $locked = $this;

        if ($locked->status === PayoutStatus::Paid) {
            $tooMuch = to_paisa($locked->amount) - $paisa;
            if ($tooMuch > 0) {
                $locked->forceFill(['note' => 'Cancelled after we paid the owner: '.taka($tooMuch / 100).' to get back'])->save();
                Log::critical('A booking was cancelled after its payout was paid.', ['payout_id' => $locked->id, 'to_get_back' => $tooMuch / 100]);
            }

            return;
        }

        $locked->changeAmount($paisa, $paisa > to_paisa($locked->amount) ? 'The booking was cancelled, so no commission is taken' : 'The booking was cancelled');
    }

    /** @return bool false when it was paid, or changed, in the meantime */
    public function adjust(int $paisa, int $expected, string $note): bool
    {
        return DB::transaction(function () use ($paisa, $expected, $note): bool {
            $locked = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isOpen() || to_paisa($locked->amount) !== $expected) {
                return false;
            }
            $locked->changeAmount($paisa, $note);

            return true;
        });
    }

    /** An admin transferred the money. */
    public function markPaid(User $admin, string $transactionId, string $accountFingerprint, int $expected): bool
    {
        $paid = DB::transaction(function () use ($admin, $transactionId, $accountFingerprint, $expected): ?self {
            $locked = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
            $account = $locked->owner->payoutAccount()->first();
            if ($locked->status !== PayoutStatus::Ready || to_paisa($locked->amount) !== $expected || $account?->fingerprint() !== $accountFingerprint) {
                return null;
            }
            $locked->forceFill([
                'status' => PayoutStatus::Paid, 'paid_to' => $account->summary(), 'transaction_id' => $transactionId,
                'paid_by' => $admin->id, 'paid_at' => now(),
            ])->save();

            return $locked;
        });

        if ($paid) {
            $code = $paid->booking->booking_code;
            rescue(fn () => $paid->owner->notify(new OwnerMoneyUpdate("Payout for $code", [
                'We sent you '.taka($paid->amount)." for booking $code.",
                "Transaction ID: $transactionId.",
                'Sent to: '.$paid->paid_to.'.',
            ])));
        }

        return $paid !== null;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [PayoutStatus::OnHold, PayoutStatus::Ready], true);
    }

    private function changeAmount(int $paisa, string $note): void
    {
        $this->forceFill([
            'amount' => $paisa > 0 ? from_paisa($paisa) : $this->amount,
            'status' => $paisa > 0 ? $this->status : PayoutStatus::Cancelled,
            'note' => $note,
        ])->save();
    }
}
