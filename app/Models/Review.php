<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\ReportStatus;
use App\Enums\ReviewStatus;
use App\Notifications\ReviewUpdate;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** A customer's rating and comment after a completed booking. */
#[Fillable(['venue_id', 'user_id', 'rating', 'comment'])]
class Review extends Model
{
    public const RATINGS = [5 => 'Excellent', 4 => 'Good', 3 => 'Okay', 2 => 'Poor', 1 => 'Very bad'];

    protected $attributes = ['status' => 'visible'];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'status' => ReviewStatus::class,
            'report_status' => ReportStatus::class,
            'replied_at' => 'datetime',
            'reported_at' => 'datetime',
            'moderated_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class)->withTrashed();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function moderatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by')->withTrashed();
    }

    public function scopeVisible(Builder $query): void
    {
        $query->where('reviews.status', ReviewStatus::Visible);
    }

    public function scopeReported(Builder $query): void
    {
        $query->where('reviews.report_status', ReportStatus::Open);
    }

    public function authorName(): string
    {
        return self::publicName($this->customer);
    }

    /** Public pages show "Rahim U.", not the full name. */
    public static function publicName(User $customer): string
    {
        $names = preg_split('/\s+/u', trim($customer->name));
        while (count($names) > 1 && preg_match('/^(md|mst|mr|mrs|ms|miss|dr|prof|engr)\.?$/i', $names[0])) {
            array_shift($names); // "Md. Rahim Uddin" is "Rahim U." too
        }

        return $names[0].(count($names) > 1 ? ' '.Str::upper(mb_substr(end($names), 0, 1)).'.' : '');
    }

    /** @return ?self null when the booking can't be reviewed (any more) */
    public static function post(Booking $booking, int $rating, string $comment): ?self
    {
        $review = DB::transaction(function () use ($booking, $rating, $comment): ?self {
            self::lockVenue($booking->venue_id);
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== BookingStatus::Completed || $locked->review()->exists()) {
                return null;
            }
            $review = $locked->review()->create([
                'venue_id' => $locked->venue_id, 'user_id' => $locked->user_id, 'rating' => $rating, 'comment' => $comment,
            ]);
            $locked->venue->refreshRating();

            return $review;
        });
        $review && rescue(fn () => $review->venue->owner?->notify(new ReviewUpdate($review, 'posted')));

        return $review;
    }

    public function reply(string $text): bool
    {
        $changed = $this->change(
            fn (self $r) => $r->status === ReviewStatus::Visible && $r->owner_reply === null,
            ['owner_reply' => $text, 'replied_at' => now()],
        );
        $changed && rescue(fn () => $this->customer->notify(new ReviewUpdate($this, 'replied')));

        return $changed;
    }

    /** Once per review: after an admin decided, the owner can't report it again. */
    public function report(string $reason): bool
    {
        return $this->change(
            fn (self $r) => $r->status === ReviewStatus::Visible && $r->report_status === null,
            ['report_status' => ReportStatus::Open, 'report_reason' => $reason, 'reported_at' => now()],
        );
    }

    /** The report was not justified. */
    public function keep(User $admin): bool
    {
        $changed = $this->change(
            fn (self $r) => $r->status === ReviewStatus::Visible && $r->report_status === ReportStatus::Open,
            ['report_status' => ReportStatus::Kept, 'moderated_by' => $admin->id, 'moderated_at' => now()],
        );
        if ($changed) {
            ActivityLog::record('review.kept', $this);
            rescue(fn () => $this->venue->owner?->notify(new ReviewUpdate($this, 'kept')));
        }

        return $changed;
    }

    /** Also possible without a report. */
    public function remove(User $admin, string $reason): bool
    {
        $wasReported = $this->report_status !== null;
        $changed = $this->change(
            fn (self $r) => $r->status === ReviewStatus::Visible,
            [
                'status' => ReviewStatus::Removed, 'removal_reason' => $reason, 'moderated_by' => $admin->id, 'moderated_at' => now(),
                ...($wasReported ? ['report_status' => ReportStatus::Removed] : []),
            ],
        );
        if ($changed) {
            ActivityLog::record('review.removed', $this, ['reason' => $reason]);
            rescue(fn () => $this->customer->notify(new ReviewUpdate($this, 'removed')));
            $wasReported && rescue(fn () => $this->venue->owner?->notify(new ReviewUpdate($this, 'report_accepted')));
        }

        return $changed;
    }

    /** It was removed by mistake. */
    public function restore(User $admin): bool
    {
        $changed = $this->change(
            fn (self $r) => $r->status === ReviewStatus::Removed,
            [
                'status' => ReviewStatus::Visible, 'removal_reason' => null, 'moderated_by' => $admin->id, 'moderated_at' => now(),
                ...($this->report_status !== null ? ['report_status' => ReportStatus::Kept] : []),
            ],
        );
        $changed && ActivityLog::record('review.restored', $this);

        return $changed;
    }

    /** Always the venue first: its rating is written last, and two people would otherwise wait for each other. */
    private static function lockVenue(int $id): void
    {
        Venue::withTrashed()->whereKey($id)->lockForUpdate()->toBase()->value('id');
    }

    /** @param  callable(self): bool  $allowed  checked on the locked row, so two people can't decide at once */
    private function change(callable $allowed, array $changes): bool
    {
        return DB::transaction(function () use ($allowed, $changes): bool {
            self::lockVenue($this->venue_id);
            $locked = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
            $ok = $allowed($locked);
            if ($ok) {
                $locked->forceFill($changes)->save();
                isset($changes['status']) && $locked->venue->refreshRating();
            }
            $this->setRawAttributes($locked->getAttributes(), true);

            return $ok;
        });
    }
}
