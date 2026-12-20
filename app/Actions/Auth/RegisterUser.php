<?php

namespace App\Actions\Auth;

use App\Enums\UserRole;
use App\Models\Prospect;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Creates a customer or owner account. Owners also get their owner_profiles row.
 * Used by the sign-up form and by "Sign up with Google".
 */
class RegisterUser
{
    /**
     * @param  array{name:string, email:string, password?:?string, phone?:?string, google_id?:?string, avatar?:?string}  $data
     */
    public function handle(UserRole $role, array $data, ?string $businessName = null, bool $emailVerified = false): User
    {
        abort_unless(in_array($role, [UserRole::Customer, UserRole::Owner], true), 422, 'Only customers and owners can sign up.');

        return DB::transaction(function () use ($role, $data, $businessName, $emailVerified) {
            $user = User::create([...$data, 'role' => $role]);

            // With verification switched off (config/auth.php → verify_email) every new account is verified at once,
            // so no verification email goes out and the "verified" middleware lets the user through.
            if ($emailVerified || ! config('auth.verify_email')) {
                $user->markEmailAsVerified();
            }

            if ($role === UserRole::Owner) {
                $user->ownerProfile()->create([
                    'business_name' => $businessName ?: $user->name,
                    'business_phone' => $user->phone,
                ]);
                Prospect::create(['user_id' => $user->id]); // our lead until their first venue is public
            }

            return $user;
        });
    }
}
