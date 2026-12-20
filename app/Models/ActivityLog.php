<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

#[Fillable(['actor_id', 'action', 'subject_type', 'subject_id', 'properties', 'ip_address'])]
class ActivityLog extends Model
{
    public const UPDATED_AT = null; // log rows are never changed

    protected function casts(): array
    {
        return ['properties' => 'array', 'created_at' => 'datetime'];
    }

    public static function record(string $action, ?Model $subject = null, array $properties = []): self
    {
        return static::create([
            'actor_id' => auth()->id(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'properties' => $properties ?: null,
            'ip_address' => request()->ip(),
        ]);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id')->withTrashed();
    }

    /** "venue.commission_changed" => "Venue commission changed" */
    public function label(): string
    {
        return Str::of($this->action)->replace(['.', '_'], ' ')->ucfirst()->toString();
    }

    /** What it was about, e.g. "Grand Hall" or "AJ-2026-000012". */
    public function subjectLabel(): ?string
    {
        if (! $this->subject_type) {
            return null;
        }
        $subject = $this->subject;
        $name = match (true) {
            $subject instanceof Prospect, $subject instanceof Page => null,
            default => $subject?->name ?? $subject?->booking_code ?? $subject?->code ?? $subject?->reference,
        } ?? $this->properties['venue'] ?? $this->properties['name'] ?? $this->properties['page'] ?? null;

        return $name ?? Str::headline(class_basename($this->subject_type)).' #'.$this->subject_id;
    }

    /** @return array<string, string> the details, readable */
    public function details(): array
    {
        return collect($this->properties ?? [])->mapWithKeys(fn ($value, $key) => [
            ucfirst(str_replace('_', ' ', (string) $key)) => is_array($value) ? (implode(', ', array_map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v), $value)) ?: 'none') : (string) $value,
        ])->all();
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
