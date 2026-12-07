<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\RegisterUser;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

class GoogleController extends Controller
{
    /**
     * GET  = "Continue with Google" on the log-in card (new accounts become customers).
     * POST = "Sign up with Google" on the sign-up card: uses the chosen role and business name.
     */
    public function redirect(Request $request): RedirectResponse|SymfonyRedirect
    {
        if (! config('services.google.client_id')) {
            return redirect()->route('login')->with('error', 'Google login is not set up yet. Use email and password.');
        }

        if ($request->isMethod('post')) {
            $signup = $request->validate([
                'role' => ['required', 'in:customer,owner'],
                'business_name' => ['nullable', 'required_if:role,owner', 'string', 'max:255'],
                'terms' => ['accepted'],
            ], [
                'business_name.required_if' => 'Venue owners need a business name.',
                'terms.accepted' => 'Please agree to the Terms and Refund policy.',
            ]);
            $request->session()->put('google_signup', $signup);
        } else {
            $request->session()->forget('google_signup');
        }

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request, RegisterUser $registerUser): RedirectResponse
    {
        try {
            $google = Socialite::driver('google')->user();
        } catch (Throwable $e) {
            report($e); // written to storage/logs/laravel.log so the real cause can be found

            return redirect()->route('login')->with('error', 'Google login was cancelled or failed. Please try again.');
        }

        $signup = $request->session()->pull('google_signup');
        $email = strtolower($google->getEmail());

        $user = User::where('google_id', $google->getId())->first()
            ?? User::where('email', $email)->first();

        if ($user) {
            // Existing account: link Google to it. One account keeps one role, so the sign-up choice is ignored.
            $user->forceFill([
                'google_id' => $google->getId(),
                'avatar' => $user->avatar ?? $google->getAvatar(),
            ])->save();

            if (! $user->hasVerifiedEmail()) {
                $user->markEmailAsVerified(); // Google has verified this address
            }
        } else {
            $user = $registerUser->handle(
                UserRole::from($signup['role'] ?? UserRole::Customer->value),
                [
                    'name' => $google->getName() ?: $email,
                    'email' => $email,
                    'google_id' => $google->getId(),
                    'avatar' => $google->getAvatar(),
                ],
                $signup['business_name'] ?? null,
                emailVerified: true,
            );
        }

        if ($user->isSuspended()) {
            return redirect()->route('login')->with('error', 'Your account is suspended. Contact support if you think this is a mistake.');
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended($user->homeUrl());
    }
}
