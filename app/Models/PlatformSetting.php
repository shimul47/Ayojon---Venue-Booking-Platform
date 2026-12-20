<?php

namespace App\Models;

use App\Support\Settings;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

#[Fillable(['key', 'value', 'type', 'group', 'description', 'updated_by'])]
class PlatformSetting extends Model
{
    protected static function booted(): void
    {
        static::saved(fn () => Settings::flush());
        static::deleted(fn () => Settings::flush());
    }

    /**
     * Saves several settings at once.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, string> what changed, e.g. ['commission_rate' => '5 → 7.5']
     */
    public static function store(array $values, User $by): array
    {
        $changes = DB::transaction(function () use ($values, $by): array {
            $changes = [];
            foreach ($values as $key => $value) {
                $setting = static::where('key', $key)->lockForUpdate()->first()
                    ?? new static(['key' => $key, 'type' => match (true) { is_array($value) => 'json', $key === 'commission_rate' => 'decimal', is_numeric($value) => 'integer', default => 'string' }]);
                $old = $setting->typedValue();
                $setting->value = is_array($value) ? json_encode($value) : (string) $value;
                if ($setting->exists && $setting->typedValue() === $old) {
                    continue;
                }
                $setting->updated_by = $by->id;
                $setting->save();
                $changes[$key] = self::text($old).' → '.self::text($setting->typedValue());
            }

            return $changes;
        });
        Settings::flush(); // again: until the commit, another visitor could have cached the old values

        return $changes;
    }

    private static function text(mixed $value): string
    {
        return is_array($value) ? implode(', ', $value) : (string) $value;
    }

    public function typedValue(): mixed
    {
        if ($this->value === null) {
            return null;
        }

        return match ($this->type) {
            'integer' => (int) $this->value,
            'decimal' => (float) $this->value,
            'boolean' => filter_var($this->value, FILTER_VALIDATE_BOOLEAN),
            'json' => json_decode($this->value, true),
            default => $this->value,
        };
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
