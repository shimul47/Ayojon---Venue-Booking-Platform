<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Permission;
use App\Models\User;
use App\Notifications\ModeratorInvite;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Customers and owners (users.manage). The team, moderators and super admins, is only for super admins:
 * otherwise a moderator could give themselves more rights.
 */
class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $team = [UserRole::Moderator, UserRole::SuperAdmin];
        $users = fn () => User::query()->when($search !== '', function (Builder $query) use ($search) {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn (Builder $q) => $q->whereLike('name', $like)->orWhereLike('email', $like)->orWhereLike('phone', $like)
                ->orWhereHas('ownerProfile', fn (Builder $profile) => $profile->whereLike('business_name', $like)));
        });
        $tabs = [
            'customers' => fn () => $users()->where('role', UserRole::Customer),
            'owners' => fn () => $users()->where('role', UserRole::Owner),
            'suspended' => fn () => $users()->where('status', UserStatus::Suspended)
                ->when(! $request->user()->isSuperAdmin(), fn ($q) => $q->whereNotIn('role', $team)),
        ];
        if ($request->user()->isSuperAdmin()) {
            $tabs['team'] = fn () => $users()->whereIn('role', $team);
        }
        $tab = is_string($request->query('tab')) && isset($tabs[$request->query('tab')]) ? $request->query('tab') : 'customers';

        return view('admin.users.index', [
            'tab' => $tab,
            'search' => $search,
            'counts' => array_map(fn ($query) => $query()->count(), $tabs),
            'users' => $tabs[$tab]()->with('ownerProfile')->latest('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function show(Request $request, User $user): View
    {
        $this->authorizeView($request, $user);
        $bookings = fn () => $user->isOwner() ? Booking::forOwner($user) : $user->bookings();
        $user->load(['ownerProfile.city', 'venues.city', 'permissions', 'activityLogs.actor']);

        return view('admin.users.show', [
            'user' => $user,
            'canModerate' => $user->canBeModeratedBy($request->user()),
            'bookingCount' => $bookings()->count(),
            'upcoming' => $bookings()->where('status', BookingStatus::Confirmed)->count(),
            'waiting' => $bookings()->whereIn('status', [BookingStatus::Pending, BookingStatus::Approved])->count(),
        ]);
    }

    public function suspend(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->canBeModeratedBy($request->user()), 403);
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']], ['reason.required' => 'Write a reason. The user sees it.'])['reason'];

        return $user->suspend($reason)
            ? $this->back($user)->with('status', $user->name.' is suspended and logged out.')
            : $this->back($user)->with('error', 'This account is already suspended.');
    }

    public function reactivate(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->canBeModeratedBy($request->user()), 403);

        return $user->reactivate()
            ? $this->back($user)->with('status', $user->name.' can log in again.')
            : $this->back($user)->with('error', 'This account is not suspended.');
    }

    /** From here on: super admins only (see routes/web.php). */
    public function create(): View
    {
        return view('admin.users.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => is_string($request->input('email')) ? strtolower(trim($request->input('email'))) : null]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            ...$this->permissionRules(),
        ], ['email.unique' => 'This address already has an account. One account has one role, so use another address.']);

        $moderator = DB::transaction(function () use ($data, $request): User {
            $moderator = User::create(['name' => $data['name'], 'email' => $data['email'], 'role' => UserRole::Moderator]);
            $moderator->grant($data['permissions'] ?? [], $request->user());

            return $moderator;
        });

        return $this->invite($moderator);
    }

    public function permissions(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === UserRole::Moderator, 404);
        $user->grant($request->validate($this->permissionRules())['permissions'] ?? [], $request->user());

        return $this->back($user)->with('status', 'Permissions saved. They apply at once.');
    }

    /** Sends the link to choose a password, as long as they have never logged in. */
    public function invite(User $user): RedirectResponse
    {
        abort_unless($user->neverLoggedIn(), 404);
        $sent = rescue(function () use ($user) {
            $user->notify(new ModeratorInvite);

            return true;
        }, false);

        return $sent
            ? $this->back($user)->with('status', 'We emailed '.$user->email.' a link to choose a password.')
            : $this->back($user)->with('error', 'The account exists, but the email could not be sent. Try "Send the link again" later.');
    }

    private function permissionRules(): array
    {
        return ['permissions' => ['array'], 'permissions.*' => ['string', Rule::in(array_keys(Permission::ALL))]];
    }

    private function authorizeView(Request $request, User $user): void
    {
        abort_if($user->isAdmin() && ! $request->user()->isSuperAdmin(), 403);
    }

    private function back(User $user): RedirectResponse
    {
        return redirect()->route('admin.users.show', $user);
    }
}
