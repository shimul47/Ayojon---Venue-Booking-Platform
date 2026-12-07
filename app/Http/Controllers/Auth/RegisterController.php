<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\RegisterUser;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(RegisterRequest $request, RegisterUser $registerUser): RedirectResponse
    {
        $user = $registerUser->handle(
            UserRole::from($request->validated('role')),
            $request->safe()->only(['name', 'email', 'phone', 'password']),
            $request->validated('business_name'),
        );

        event(new Registered($user)); // sends the verification email, only if the account isn't verified yet

        Auth::login($user);
        $request->session()->regenerate();

        return redirect($user->homeUrl())->with('status', $user->hasVerifiedEmail()
            ? 'Welcome to '.config('app.name').', '.$user->name.'!'
            : 'Welcome! We sent a verification link to '.$user->email.'.');
    }
}
