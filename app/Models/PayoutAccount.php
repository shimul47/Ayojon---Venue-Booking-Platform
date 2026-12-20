<?php

namespace App\Models;

use App\Enums\TransferMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Where an owner receives their payouts. */
#[Fillable(['method', 'account_name', 'account_number', 'bank_name', 'branch', 'routing_number'])]
class PayoutAccount extends Model
{
    protected function casts(): array
    {
        return ['method' => TransferMethod::class];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** "Bank transfer, City Bank (Gulshan), routing 225261732, 1234567890, Nusrat Events" */
    public function summary(): string
    {
        $bank = $this->bank_name ? $this->bank_name.($this->branch ? " ({$this->branch})" : '') : null;

        return implode(', ', array_filter([
            $this->method->label(), $bank, $this->routing_number ? 'routing '.$this->routing_number : null, $this->account_number, $this->account_name,
        ]));
    }

    /** Changes whenever the account changes, so an admin can't mark a transfer to an account they didn't see. */
    public function fingerprint(): string
    {
        return hash('sha256', $this->summary());
    }
}
