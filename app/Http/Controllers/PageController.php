<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\RefundPolicyRule;
use App\Support\Settings;
use Illuminate\View\View;

/** Terms, refund policy, privacy, about and contact. */
class PageController extends Controller
{
    public function __invoke(string $page): View
    {
        return view('page', [
            'page' => Page::forSlug($page),
            'rules' => $page === 'refund-policy' ? RefundPolicyRule::active()->get() : collect(),
            'email' => $page === 'contact' ? Settings::supportEmail() : null,
        ]);
    }
}
