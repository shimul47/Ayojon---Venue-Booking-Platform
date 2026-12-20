<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\File;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/** A content page. The table only holds pages an admin has edited; the original text is in resources/pages. */
#[Fillable(['slug', 'body'])]
class Page extends Model
{
    public const TITLES = [
        'terms' => 'Terms',
        'refund-policy' => 'Refund policy',
        'privacy' => 'Privacy',
        'about' => 'About us',
        'contact' => 'Contact',
    ];

    public static function forSlug(string $slug): self
    {
        abort_unless(isset(self::TITLES[$slug]), 404);

        return static::where('slug', $slug)->first() ?? new static(['slug' => $slug, 'body' => File::get(resource_path("pages/$slug.md"))]);
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by')->withTrashed();
    }

    public function title(): string
    {
        return self::TITLES[$this->slug];
    }

    /** HTML written in the text is removed, and so are links like javascript: */
    public function html(): HtmlString
    {
        return new HtmlString(Str::markdown($this->body, ['html_input' => 'strip', 'allow_unsafe_links' => false]));
    }
}
