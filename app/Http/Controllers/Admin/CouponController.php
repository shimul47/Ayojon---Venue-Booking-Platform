<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CouponRequest;
use App\Models\ActivityLog;
use App\Models\Coupon;
use App\Models\Venue;
use App\Models\VenueCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CouponController extends Controller
{
    public function index(): View
    {
        return view('admin.coupons.index', [
            'coupons' => Coupon::with(['venue', 'category'])->withCount('uses')->latest('id')->paginate(20),
        ]);
    }

    public function create(): View
    {
        return $this->form(new Coupon(['is_active' => true, 'per_customer_limit' => 1]));
    }

    public function store(CouponRequest $request): RedirectResponse
    {
        $coupon = new Coupon($request->validated());
        $coupon->created_by = $request->user()->id;
        $coupon->save();
        ActivityLog::record('coupon.created', $coupon, ['code' => $coupon->code]);

        return redirect()->route('admin.coupons.index')->with('status', "Coupon {$coupon->code} created.");
    }

    public function edit(Coupon $coupon): View
    {
        return $this->form($coupon);
    }

    /** Bookings that already have the coupon keep their discount. */
    public function update(CouponRequest $request, Coupon $coupon): RedirectResponse
    {
        $coupon->update($request->validated());
        ActivityLog::record('coupon.updated', $coupon, ['code' => $coupon->code, 'changed' => array_keys($coupon->getChanges())]);

        return redirect()->route('admin.coupons.index')->with('status', "Coupon {$coupon->code} saved.");
    }

    private function form(Coupon $coupon): View
    {
        return view('admin.coupons.form', [
            'coupon' => $coupon,
            'venues' => Venue::orderBy('name')->pluck('name', 'id'),
            'categories' => VenueCategory::orderBy('sort_order')->pluck('name', 'id'),
        ]);
    }
}
