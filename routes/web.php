<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Owner;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PresetController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\VenueController;
use App\Http\Controllers\WishlistController;
use App\Models\Page;
use Illuminate\Support\Facades\Route;

/*
| Public site: search, venue page, preset (visitors keep their preset in the browser)
*/
Route::get('/', HomeController::class)->name('home');
Route::get('venues/{venue:slug}', [VenueController::class, 'show'])->name('venues.show');
Route::get('preset', [PresetController::class, 'edit'])->name('preset.edit');
Route::get('{page}', PageController::class)->whereIn('page', array_keys(Page::TITLES))->name('pages.show'); // terms, privacy...

Route::middleware(['auth', 'role:customer'])->group(function () {
    Route::get('venues/{venue:slug}/book', [BookingController::class, 'create'])->name('bookings.create');
    Route::post('venues/{venue:slug}/book', [BookingController::class, 'store'])->middleware('throttle:10,1')->name('bookings.store');
    Route::get('my-bookings', [BookingController::class, 'index'])->name('bookings.index');
    Route::get('my-bookings/{booking:booking_code}', [BookingController::class, 'show'])->name('bookings.show');
    Route::post('my-bookings/{booking:booking_code}/cancel', [BookingController::class, 'cancel'])->name('bookings.cancel');
    Route::post('my-bookings/{booking:booking_code}/cancel-paid', [BookingController::class, 'cancelPaid'])->name('bookings.cancel-paid');
    Route::post('my-bookings/{booking:booking_code}/pay', [PaymentController::class, 'store'])->middleware('throttle:10,1')->name('bookings.pay');
    Route::get('my-bookings/{booking:booking_code}/payment', [PaymentController::class, 'return'])->name('bookings.payment.return'); // back from Stripe
    Route::post('my-bookings/{booking:booking_code}/coupon', [PaymentController::class, 'applyCoupon'])->middleware('throttle:10,1')->name('bookings.coupon.apply');
    Route::delete('my-bookings/{booking:booking_code}/coupon', [PaymentController::class, 'removeCoupon'])->name('bookings.coupon.remove');

    Route::post('my-bookings/{booking:booking_code}/review', [ReviewController::class, 'store'])->middleware('throttle:10,1')->name('bookings.review');

    Route::get('venues/{venue:slug}/message', [MessageController::class, 'startAsCustomer'])->name('messages.start');
    Route::post('venues/{venue:slug}/message', [MessageController::class, 'sendAsCustomer'])->middleware('throttle:messages');

    Route::get('wishlist', [WishlistController::class, 'index'])->name('wishlist.index');
    Route::post('venues/{venue:slug}/wishlist', [WishlistController::class, 'toggle'])->name('wishlist.toggle');

    Route::put('preset', [PresetController::class, 'update'])->name('preset.update');
    Route::patch('preset/toggle', [PresetController::class, 'toggle'])->name('preset.toggle');
    Route::delete('preset', [PresetController::class, 'destroy'])->name('preset.destroy');
});

/*
| Messages between customers and owners, and their notifications
*/
Route::middleware(['auth', 'role:customer,owner'])->prefix('notifications')->name('notifications.')->controller(NotificationController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('read', 'readAll')->name('read');
    Route::get('{id}', 'open')->name('open');
});

Route::middleware(['auth', 'role:customer,owner'])->prefix('messages')->name('messages.')->controller(MessageController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('{conversation}', 'show')->name('show');
    Route::post('{conversation}', 'reply')->middleware('throttle:messages')->name('reply');
});

/*
| Authentication
*/
Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store']);
    Route::get('register', [RegisterController::class, 'create'])->name('register');
    Route::post('register', [RegisterController::class, 'store']);

    Route::get('forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
    Route::post('forgot-password', [PasswordResetController::class, 'sendLink'])->middleware('throttle:6,1')->name('password.email');
    Route::get('reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('reset-password', [PasswordResetController::class, 'update'])->name('password.store');

    Route::match(['get', 'post'], 'auth/google/redirect', [GoogleController::class, 'redirect'])->name('auth.google.redirect');
    Route::get('auth/google/callback', [GoogleController::class, 'callback'])->name('auth.google.callback');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('verify-email', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('verify-email/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:6,1')->name('verification.send');
});

/*
| Owner portal (venue owners must verify their email first)
*/
Route::middleware(['auth', 'verified', 'role:owner'])->prefix('owner')->name('owner.')->group(function () {
    Route::get('/', Owner\DashboardController::class)->name('dashboard');

    Route::get('profile', [Owner\ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('profile', [Owner\ProfileController::class, 'update'])->name('profile.update');

    Route::get('reviews', [Owner\ReviewController::class, 'index'])->name('reviews.index');
    Route::post('reviews/{review}/reply', [Owner\ReviewController::class, 'reply'])->name('reviews.reply');
    Route::post('reviews/{review}/report', [Owner\ReviewController::class, 'report'])->name('reviews.report');

    Route::get('money', [Owner\MoneyController::class, 'index'])->name('money.index');
    Route::put('money/account', [Owner\MoneyController::class, 'updateAccount'])->middleware('throttle:10,1')->name('payout-account.update');
    Route::post('commissions/{commission}/pay', [Owner\MoneyController::class, 'pay'])->middleware('throttle:10,1')->name('commissions.pay');
    Route::get('commissions/{commission}/payment', [Owner\MoneyController::class, 'return'])->name('commissions.return'); // back from Stripe

    Route::resource('venues', Owner\VenueController::class)->except('show');

    Route::get('bookings', [Owner\BookingController::class, 'index'])->name('bookings.index');
    Route::get('bookings/{booking:booking_code}', [Owner\BookingController::class, 'show'])->name('bookings.show');
    Route::post('bookings/{booking:booking_code}/approve', [Owner\BookingController::class, 'approve'])->name('bookings.approve');
    Route::post('bookings/{booking:booking_code}/reject', [Owner\BookingController::class, 'reject'])->name('bookings.reject');
    Route::post('bookings/{booking:booking_code}/balance-paid', [Owner\BookingController::class, 'balancePaid'])->name('bookings.balance-paid');

    Route::get('bookings/{booking:booking_code}/message', [MessageController::class, 'startAsOwner'])->name('bookings.message');
    Route::post('bookings/{booking:booking_code}/message', [MessageController::class, 'sendAsOwner'])->middleware('throttle:messages');

    Route::get('leads', [Owner\LeadController::class, 'index'])->name('leads.index');
    Route::get('leads/{lead}', [Owner\LeadController::class, 'show'])->name('leads.show');
    Route::put('leads/{lead}', [Owner\LeadController::class, 'update'])->name('leads.update');
    Route::post('leads/{lead}/notes', [Owner\LeadController::class, 'note'])->name('leads.note');

    Route::get('reports', [Owner\ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/csv', [Owner\ReportController::class, 'csv'])->middleware('throttle:20,1')->name('reports.csv');
    Route::get('reports/pdf', [Owner\ReportController::class, 'pdf'])->middleware('throttle:20,1')->name('reports.pdf');

    Route::get('calendar', [Owner\AvailabilityController::class, 'index'])->name('calendar');
    Route::post('calendar/blocks', [Owner\AvailabilityController::class, 'store'])->name('blocks.store');
    Route::delete('calendar/blocks/{block}', [Owner\AvailabilityController::class, 'destroy'])->name('blocks.destroy');

    // scopeBindings: a space or media id in the URL must belong to the venue in the URL.
    Route::scopeBindings()->group(function () {
        Route::resource('venues.spaces', Owner\SpaceController::class)->except(['index', 'show']);

        Route::post('venues/{venue}/media', [Owner\VenueMediaController::class, 'store'])->name('venues.media.store');
        Route::patch('venues/{venue}/media/{media}/cover', [Owner\VenueMediaController::class, 'cover'])->name('venues.media.cover');
        Route::delete('venues/{venue}/media/{media}', [Owner\VenueMediaController::class, 'destroy'])->name('venues.media.destroy');
    });
});

/*
| Admin portal (super admins and moderators; each page also checks its permission)
*/
Route::middleware(['auth', 'role:moderator,super_admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', Admin\DashboardController::class)->name('dashboard');

    Route::middleware('can:venues.moderate')->controller(Admin\VenueApprovalController::class)->group(function () {
        Route::get('venues', 'index')->name('venues.index');
        Route::get('venues/{venue}', 'show')->name('venues.show');
        Route::post('venues/{venue}/approve', 'approve')->name('venues.approve');
        Route::post('venues/{venue}/reject', 'reject')->name('venues.reject');
        Route::post('venues/{venue}/suspend', 'suspend')->name('venues.suspend');
        Route::post('venues/{venue}/reactivate', 'reactivate')->name('venues.reactivate');
    });

    Route::middleware('can:refunds.manage')->controller(Admin\PaymentController::class)->prefix('payments')->name('payments.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{payment}', 'show')->name('show');
        Route::post('{payment}/refund', 'refund')->name('refund');
        Route::post('{payment}/cancel-booking', 'cancelBooking')->name('cancel-booking');
        Route::post('{payment}/accept', 'accept')->name('accept');
        Route::post('{payment}/handled', 'handled')->name('handled');
    });

    Route::middleware('can:payouts.manage')->group(function () {
        Route::get('payouts', [Admin\PayoutController::class, 'index'])->name('payouts.index');
        Route::get('payouts/{payout}', [Admin\PayoutController::class, 'show'])->name('payouts.show');
        Route::post('payouts/{payout}/paid', [Admin\PayoutController::class, 'paid'])->name('payouts.paid');
        Route::post('payouts/{payout}/adjust', [Admin\PayoutController::class, 'adjust'])->name('payouts.adjust');

        Route::get('commissions', [Admin\CommissionController::class, 'index'])->name('commissions.index');
        Route::get('commissions/{commission}', [Admin\CommissionController::class, 'show'])->name('commissions.show');
        Route::post('commissions/{commission}/paid', [Admin\CommissionController::class, 'paid'])->name('commissions.paid');
        Route::post('commissions/{commission}/waive', [Admin\CommissionController::class, 'waive'])->name('commissions.waive');
    });

    Route::middleware('can:reviews.moderate')->controller(Admin\ReviewController::class)->prefix('reviews')->name('reviews.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('{review}/keep', 'keep')->name('keep');
        Route::post('{review}/remove', 'remove')->name('remove');
        Route::post('{review}/restore', 'restore')->name('restore');
    });

    Route::middleware('can:leads.manage')->controller(Admin\LeadController::class)->prefix('leads')->name('leads.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('create', 'create')->name('create');
        Route::get('owners', 'owners')->name('owners');
        Route::post('/', 'store')->name('store');
        Route::get('{prospect}', 'show')->name('show');
        Route::put('{prospect}', 'update')->name('update');
        Route::post('{prospect}/notes', 'note')->name('note');
    });

    Route::middleware('can:users.manage')->controller(Admin\UserController::class)->prefix('users')->name('users.')->group(function () {
        Route::get('/', 'index')->name('index');

        // The team: otherwise a moderator could give themselves more rights.
        Route::middleware('role:super_admin')->group(function () {
            Route::get('create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::put('{user}/permissions', 'permissions')->name('permissions');
            Route::post('{user}/invite', 'invite')->name('invite');
        });

        Route::get('{user}', 'show')->name('show');
        Route::post('{user}/suspend', 'suspend')->name('suspend');
        Route::post('{user}/reactivate', 'reactivate')->name('reactivate');
    });

    Route::middleware('can:bookings.view')->group(function () {
        Route::get('bookings', [Admin\BookingController::class, 'index'])->name('bookings.index');
        Route::get('bookings/{booking:booking_code}', [Admin\BookingController::class, 'show'])->name('bookings.show');
    });

    Route::middleware('can:settings.manage')->controller(Admin\SettingController::class)->prefix('rules')->name('settings.')->group(function () {
        Route::get('/', 'edit')->name('edit');
        Route::put('/', 'update')->name('update');
        Route::put('refund-policy', 'refundPolicy')->name('refund-policy');
        Route::put('venue-commission', 'venueCommission')->name('venue-commission');
    });

    Route::middleware('can:content.manage')->controller(Admin\ContentController::class)->prefix('content')->name('content.')->group(function () {
        Route::get('/', 'pages')->name('pages');
        Route::get('pages/{page}', 'editPage')->name('pages.edit');
        Route::put('pages/{page}', 'updatePage')->name('pages.update');
        Route::get('{list}', 'index')->whereIn('list', array_keys(Admin\ContentController::LISTS))->name('index');
        Route::post('{list}', 'store')->whereIn('list', array_keys(Admin\ContentController::LISTS))->name('store');
        Route::put('{list}/{id}', 'update')->whereIn('list', array_keys(Admin\ContentController::LISTS))->whereNumber('id')->name('update');
    });

    Route::middleware('can:reports.view')->controller(Admin\ReportController::class)->prefix('reports')->name('reports.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('csv', 'csv')->middleware('throttle:20,1')->name('csv');
        Route::get('pdf', 'pdf')->middleware('throttle:20,1')->name('pdf');
    });

    Route::get('activity', Admin\ActivityController::class)->middleware('role:super_admin')->name('activity');

    Route::resource('coupons', Admin\CouponController::class)->except(['show', 'destroy'])->middleware('can:coupons.manage');
});
