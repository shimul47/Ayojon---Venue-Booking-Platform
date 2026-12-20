<?php

namespace App\Models\Concerns;

use App\Enums\LeadStatus;
use App\Models\LeadNote;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** What owner leads and Ayojon's own leads (prospects) have in common: a status, a follow-up date and private notes. */
trait IsLead
{
    protected function initializeIsLead(): void
    {
        $this->mergeCasts(['status' => LeadStatus::class, 'follow_up_on' => 'date']);
        $this->attributes['status'] ??= LeadStatus::New->value;
    }

    public function notes(): MorphMany
    {
        return $this->morphMany(LeadNote::class, 'subject')->latest('id');
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereIn($query->qualifyColumn('status'), LeadStatus::open());
    }

    public function scopeFollowUpDue(Builder $query): void
    {
        $query->open()->whereDate($query->qualifyColumn('follow_up_on'), '<=', today());
    }

    public function isFollowUpDue(): bool
    {
        return in_array($this->status, LeadStatus::open(), true) && $this->follow_up_on?->lte(today());
    }

    public function moveTo(LeadStatus $status, ?string $lostReason = null): void
    {
        $this->forceFill(['status' => $status, 'lost_reason' => $status === LeadStatus::Lost ? $lostReason : null])->save();
    }
}
