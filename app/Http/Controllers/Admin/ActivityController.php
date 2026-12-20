<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Who did what in the admin portal. Super admins only. */
class ActivityController extends Controller
{
    public function __invoke(Request $request): View
    {
        $person = $request->integer('person') ?: null;

        return view('admin.activity', [
            'person' => $person,
            'people' => User::withTrashed()->whereIn('id', ActivityLog::select('actor_id'))->orderBy('name')->pluck('name', 'id'),
            'logs' => ActivityLog::when($person, fn ($q) => $q->where('actor_id', $person))->with(['actor', 'subject'])->latest('id')->paginate(50)->withQueryString(),
        ]);
    }
}
