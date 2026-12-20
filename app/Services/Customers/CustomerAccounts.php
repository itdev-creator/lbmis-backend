<?php

namespace App\Services\Customers;

use App\Models\Customer;
use App\Models\Franchisee;
use App\Models\Role;
use App\Models\User;
use App\Notifications\CustomerWelcome;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Customer logins. A customer signs up themselves (pending until verified), or staff create
 * them (verified) and send a set-password link. Customers sign in with their email.
 */
class CustomerAccounts
{
    /**
     * Public sign-up: the login and a pending customer record. Admin verifies them later.
     */
    public function signUp(string $name, string $email, ?string $phone, string $password): User
    {
        return DB::transaction(function () use ($name, $email, $phone, $password) {
            $user = User::query()->create([
                'name' => $name,
                'email' => Str::lower($email),
                'phone' => $phone,
                'password' => $password,
                'is_active' => true,
            ]);
            $user->assignRole(Role::FRANCHISE_OWNER);

            Customer::query()->create([
                'user_id' => $user->id,
                'name' => $name,
                'email' => Str::lower($email),
                'phone' => $phone,
                'status' => Customer::PENDING,
            ]);

            return $user;
        });
    }

    /**
     * Makes the customer's login if they have none, then emails a link to set their password.
     */
    public function invite(Customer $customer): User
    {
        $email = Str::lower(trim((string) $customer->email));
        if ($email === '') {
            throw new CustomerException(__('Fill in the customer\'s email first.'));
        }

        $user = $customer->user;

        if ($user === null) {
            $taken = User::query()->where('email', $email)->first();
            if ($taken !== null) {
                throw new CustomerException(__('Another login already uses :email.', ['email' => $email]));
            }

            $user = DB::transaction(function () use ($customer, $email) {
                $user = new User([
                    'name' => $customer->name,
                    'email' => $email,
                    'phone' => $customer->phone,
                    'password' => Str::password(40),
                    'is_active' => true,
                ]);
                // Staff typed this email for the customer, and the link proves the customer reads it.
                $user->forceFill(['email_verified_at' => now()])->save();
                $user->assignRole(Role::FRANCHISE_OWNER);
                $customer->update(['user_id' => $user->id]);

                return $user;
            });
        }

        /** @var PasswordBroker $broker */
        $broker = Password::broker();
        $user->notify(new CustomerWelcome($broker->createToken($user)));

        return $user;
    }

    public function verify(Customer $customer, User $by): void
    {
        $customer->update([
            'status' => Customer::VERIFIED,
            'verified_by' => $by->id,
            'verified_at' => now(),
        ]);

        $user = $customer->user;
        $user?->switchFranchisee($user->franchisee_id);
    }

    public function verifyFranchisee(Franchisee $franchisee, User $by): void
    {
        $franchisee->update([
            'status' => Franchisee::VERIFIED,
            'verified_by' => $by->id,
            'verified_at' => now(),
        ]);

        // Customers with no company chosen yet start working on this one.
        foreach ($franchisee->customers()->with('user')->get() as $customer) {
            if ($customer->user !== null && $customer->user->franchisee_id === null) {
                $customer->user->switchFranchisee($franchisee->id);
            }
        }
    }

    /**
     * Links a customer to a franchisee as owner, director, partner...
     */
    public function link(Customer $customer, Franchisee $franchisee, string $position, bool $primary = false): void
    {
        $customer->franchisees()->syncWithoutDetaching([
            $franchisee->id => ['position' => $position, 'is_primary' => $primary],
        ]);

        $user = $customer->user;
        if ($user !== null && $user->franchisee_id === null) {
            $user->switchFranchisee($franchisee->id);
        }
    }

    public function unlink(Customer $customer, Franchisee $franchisee): void
    {
        $customer->franchisees()->detach($franchisee->id);

        $user = $customer->user;
        if ($user !== null && $user->franchisee_id === $franchisee->id) {
            $user->switchFranchisee(null);
        }
    }
}
