<?php

namespace App\Services\Franchisees;

use App\Models\Franchisee;
use App\Models\Role;
use App\Models\User;
use App\Notifications\FranchiseOwnerWelcome;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * The franchise owner's LBMIS login, made when the franchisee company is registered.
 *
 * The login ID is the company's SSM number (or the email). The password is never sent: SSM
 * numbers are public, so the owner gets an email with a link to set their own password.
 */
class OwnerAccounts
{
    /**
     * Creates the owner's login if the company has none yet, then emails the set-password link.
     */
    public function createAndInvite(Franchisee $franchisee): User
    {
        $loginId = User::loginIdFromSsm($franchisee->registration_no);
        $email = Str::lower(trim((string) $franchisee->email));

        if ($loginId === null || $email === '') {
            throw new OwnerAccountException(__('Fill in the SSM registration no. and email first.'));
        }

        $owner = $this->ownerOf($franchisee);

        if ($owner === null) {
            $taken = User::query()
                ->where(fn ($q) => $q->where('email', $email)->orWhere('username', $loginId))
                ->first();

            if ($taken !== null) {
                throw new OwnerAccountException($taken->email === $email
                    ? __('Another user already has the email :email.', ['email' => $email])
                    : __('Another user already signs in with SSM no. :no.', ['no' => $franchisee->registration_no]));
            }

            $owner = DB::transaction(function () use ($franchisee, $email, $loginId) {
                $user = new User([
                    'name' => $franchisee->contact_name ?: $franchisee->company_name,
                    'email' => $email,
                    'username' => $loginId,
                    'phone' => $franchisee->phone,
                    'password' => Str::password(40),
                    'franchisee_id' => $franchisee->id,
                    'is_active' => true,
                ]);
                // The admin typed this email for the company, and the link proves the owner reads it.
                $user->forceFill(['email_verified_at' => now()])->save();
                $user->assignRole(Role::FRANCHISE_OWNER);

                return $user;
            });
        }

        $this->invite($owner);

        return $owner;
    }

    /**
     * Sends a fresh set-password link. Any earlier link stops working.
     */
    public function invite(User $owner): void
    {
        /** @var PasswordBroker $broker */
        $broker = Password::broker();
        $token = $broker->createToken($owner);
        $owner->notify(new FranchiseOwnerWelcome($token));
    }

    /**
     * When the company's SSM number changes, its owner's login ID changes with it.
     */
    public function updateLoginId(Franchisee $franchisee, ?string $oldSsm): void
    {
        $old = User::loginIdFromSsm($oldSsm);
        $new = User::loginIdFromSsm($franchisee->registration_no);

        if ($old === $new) {
            return;
        }

        User::query()
            ->where('franchisee_id', $franchisee->id)
            ->when($old !== null, fn ($q) => $q->where('username', $old), fn ($q) => $q->whereNull('username'))
            ->update(['username' => $new]);
    }

    public function ownerOf(Franchisee $franchisee): ?User
    {
        return User::query()
            ->where('franchisee_id', $franchisee->id)
            ->role(Role::FRANCHISE_OWNER)
            ->orderBy('id')
            ->first();
    }
}
