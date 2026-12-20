<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                <flux:sidebar.group :heading="__('Operations')" class="grid">
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        {{ __('Dashboard') }}
                    </flux:sidebar.item>
                    @can('outlets.view')
                        <flux:sidebar.item icon="building-storefront" :href="route('outlets.index')" :current="request()->routeIs('outlets.*')" wire:navigate>
                            {{ __('Outlets') }}
                        </flux:sidebar.item>
                    @endcan
                    @can('openings.view')
                        <flux:sidebar.item icon="clipboard-document-check" :href="route('tasks.mine')" :current="request()->routeIs('tasks.*')" wire:navigate>
                            {{ __('My tasks') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="rocket-launch" :href="route('openings.index')" :current="request()->routeIs('openings.*')" wire:navigate>
                            {{ __('Openings') }}
                        </flux:sidebar.item>
                    @endcan
                    @can('sales.view')
                        <flux:sidebar.item icon="document-text" :href="route('sales-orders.index')" :current="request()->routeIs('sales-orders.*')" wire:navigate>
                            {{ __('TR forms') }}
                        </flux:sidebar.item>
                    @endcan
                    @can('customer.portal')
                        <flux:sidebar.item icon="identification" :href="route('customer.profile')" :current="request()->routeIs('customer.profile')" wire:navigate>
                            {{ __('My details and companies') }}
                        </flux:sidebar.item>
                    @endcan
                    @can('subscription.view-own')
                        <flux:sidebar.item icon="credit-card" :href="route('subscription.show')" :current="request()->routeIs('subscription.*')" wire:navigate>
                            {{ __('My subscription') }}
                        </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>

                @canany(['roles.manage', 'users.manage', 'customers.view', 'franchisees.view', 'plans.manage', 'departments.manage', 'payments.view', 'vendors.manage', 'sales.settings'])
                    <flux:sidebar.group :heading="__('Administration')" class="grid">
                        @can('customers.view')
                            <flux:sidebar.item icon="user-group" :href="route('admin.customers')" :current="request()->routeIs('admin.customers*')" wire:navigate>
                                {{ __('Customers') }}
                            </flux:sidebar.item>
                        @endcan
                        @can('franchisees.view')
                            <flux:sidebar.item icon="building-office-2" :href="route('admin.franchisees')" :current="request()->routeIs('admin.franchisees*')" wire:navigate>
                                {{ __('Franchisees') }}
                            </flux:sidebar.item>
                        @endcan
                        @can('users.manage')
                            <flux:sidebar.item icon="users" :href="route('admin.users')" :current="request()->routeIs('admin.users')" wire:navigate>
                                {{ __('Users') }}
                            </flux:sidebar.item>
                        @endcan
                        @can('roles.manage')
                            <flux:sidebar.item icon="shield-check" :href="route('admin.roles')" :current="request()->routeIs('admin.roles')" wire:navigate>
                                {{ __('Roles') }}
                            </flux:sidebar.item>
                        @endcan
                        @can('sales.settings')
                            <flux:sidebar.item icon="building-storefront" :href="route('admin.sales-companies')" :current="request()->routeIs('admin.sales-companies')" wire:navigate>
                                {{ __('Sales companies') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="tag" :href="route('admin.price-list')" :current="request()->routeIs('admin.price-list')" wire:navigate>
                                {{ __('Price list') }}
                            </flux:sidebar.item>
                        @endcan
                        @can('vendors.manage')
                            <flux:sidebar.item icon="wrench-screwdriver" :href="route('admin.vendors')" :current="request()->routeIs('admin.vendors')" wire:navigate>
                                {{ __('Vendors') }}
                            </flux:sidebar.item>
                        @endcan
                        @can('payments.view')
                            <flux:sidebar.item icon="banknotes" :href="route('admin.payments')" :current="request()->routeIs('admin.payments')" wire:navigate>
                                {{ __('Payments') }}
                            </flux:sidebar.item>
                        @endcan
                        @can('plans.manage')
                            <flux:sidebar.item icon="rectangle-stack" :href="route('admin.plans')" :current="request()->routeIs('admin.plans')" wire:navigate>
                                {{ __('Plans') }}
                            </flux:sidebar.item>
                        @endcan
                        @can('departments.manage')
                            <flux:sidebar.item icon="squares-2x2" :href="route('admin.departments')" :current="request()->routeIs('admin.departments')" wire:navigate>
                                {{ __('Departments & brands') }}
                            </flux:sidebar.item>
                        @endcan
                    </flux:sidebar.group>
                @endcanany
            </flux:sidebar.nav>

            <flux:spacer />

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
