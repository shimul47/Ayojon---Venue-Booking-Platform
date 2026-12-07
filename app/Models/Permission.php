<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['key', 'label', 'group'])]
class Permission extends Model
{
    public const ALL = [
        'venues.moderate' => ['Approve, reject and suspend venues', 'venues'],
        'reviews.moderate' => ['Hide reviews and resolve review reports', 'reviews'],
        'users.manage' => ['Suspend and reactivate users and owners', 'users'],
        'bookings.view' => ['View all bookings and their history', 'bookings'],
        'leads.manage' => ['Handle venue inquiries and prospects', 'leads'],
        'coupons.manage' => ['Create and edit coupons', 'money'],
        'payouts.manage' => ['Mark owner payouts as paid', 'money'],
        'refunds.manage' => ['Process refunds', 'money'],
        'settings.manage' => ['Change commission and platform settings', 'settings'],
        'content.manage' => ['Edit categories, cities, amenities, pages', 'content'],
        'reports.view' => ['View platform analytics and reports', 'reports'],
    ];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('granted_by')->withTimestamps();
    }
}
