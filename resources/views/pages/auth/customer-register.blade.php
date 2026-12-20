<?php

use App\Services\Customers\CustomerAccounts;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Franchise customers sign up here. They can then fill in their details and companies,
 * but see no outlets until Admin or Sales verifies them.
 */
new #[Layout('layouts::auth'), Title('Sign up')] class extends Component {
    public string $name = '';
    public string $email = '';
    public string $phone = '';
    public string $password = '';
    public string $password_confirmation = '';

    public function register(CustomerAccounts $accounts): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email', 'unique:customers,email'],
            'phone' => ['required', 'string', 'max:30'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        $user = $accounts->signUp($validated['name'], $validated['email'], $validated['phone'], $validated['password']);

        // Sends the "verify your email" message.
        event(new Registered($user));
        Auth::login($user);
        session()->regenerate();

        $this->redirectRoute('customer.profile', navigate: false);
    }
}; ?>

<div class="flex flex-col gap-6">
    <x-auth-header :title="__('Sign up as a franchise customer')" :description="__('Owners, directors and partners of LaundryBar franchisees. Our team checks your details before you can see your outlets.')" />

    <form wire:submit="register" class="flex flex-col gap-6">
        <flux:input wire:model="name" :label="__('Full name (as in IC)')" required autofocus autocomplete="name" />
        <flux:input wire:model="email" type="email" :label="__('Email address')" required autocomplete="email" placeholder="email@example.com" />
        <flux:input wire:model="phone" :label="__('Phone')" required autocomplete="tel" />
        <flux:input wire:model="password" type="password" :label="__('Password')" required autocomplete="new-password" viewable />
        <flux:input wire:model="password_confirmation" type="password" :label="__('Confirm password')" required autocomplete="new-password" viewable />

        <flux:button type="submit" variant="primary" class="w-full">{{ __('Create account') }}</flux:button>
    </form>

    <div class="text-center text-sm text-zinc-600 dark:text-zinc-400">
        {{ __('Already have an account?') }}
        <flux:link :href="route('login')" wire:navigate>{{ __('Log in') }}</flux:link>
    </div>
</div>
