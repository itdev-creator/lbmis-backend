<?php

use App\Http\Controllers\DocumentController;
use App\Http\Controllers\GkashController;
use App\Http\Controllers\OpeningFileController;
use App\Http\Controllers\PaymentRedirectController;
use App\Http\Controllers\SalesCompanyLogoController;
use App\Http\Controllers\SalesOrderFileController;
use App\Http\Controllers\SalesOrderPrintController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::redirect('/', '/dashboard')->name('home');

// GKash calls these. No session (its browser redirect arrives without our login cookie,
// and starting a new session there would sign the user out) and no CSRF token.
Route::withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class])
    ->prefix('payments/gkash')
    ->name('payments.gkash.')
    ->group(function () {
        Route::post('callback', [GkashController::class, 'callback'])->name('callback');
        Route::match(['get', 'post'], 'return', [GkashController::class, 'return'])->name('return');
    });

// Franchise customers sign up themselves; staff verify them before they see any outlet.
Route::livewire('register', 'pages::auth.customer-register')
    ->middleware(['guest', 'throttle:10,1'])
    ->name('customer.register');

Route::middleware(['auth', 'verified', 'active'])->group(function () {
    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');

    // Customers: their own details and franchisee companies.
    Route::livewire('my-details', 'pages::customer.profile')
        ->middleware('can:customer.portal')
        ->name('customer.profile');

    // Customer and franchisee documents (IC, SSM). Access is checked per file.
    Route::get('documents/{document}', DocumentController::class)->name('documents.show');

    Route::livewire('outlets', 'pages::outlets.index')
        ->middleware(['can:outlets.view', 'module:outlets'])
        ->name('outlets.index');

    // Outlet openings (URS W1, W2). Each page also limits to outlets the user may see.
    Route::middleware('can:openings.view')->group(function () {
        Route::livewire('openings', 'pages::openings.index')->name('openings.index');
        Route::livewire('openings/{opening}', 'pages::openings.show')->name('openings.show');
        Route::get('opening-files/{file}', OpeningFileController::class)->name('openings.files.show');
        Route::livewire('tasks', 'pages::tasks.mine')->name('tasks.mine');
    });

    // TR forms (Sales Confirmation Orders), URS W2 step 1.
    Route::middleware('can:sales.view')->group(function () {
        Route::livewire('sales-orders', 'pages::sales-orders.index')->name('sales-orders.index');
        Route::livewire('sales-orders/create', 'pages::sales-orders.form')->middleware('can:sales.manage')->name('sales-orders.create');
        Route::livewire('sales-orders/{salesOrder}', 'pages::sales-orders.show')->name('sales-orders.show');
        Route::livewire('sales-orders/{salesOrder}/edit', 'pages::sales-orders.form')->middleware('can:sales.manage')->name('sales-orders.edit');
        Route::get('sales-orders/{salesOrder}/print', SalesOrderPrintController::class)->name('sales-orders.print');
        Route::get('sales-order-files/{file}', SalesOrderFileController::class)->name('sales-orders.files.show');
        Route::get('sales-companies/{company}/logo', SalesCompanyLogoController::class)->name('sales-companies.logo');
    });

    // Franchise owners: their plan and the modules it unlocks.
    Route::livewire('subscription', 'pages::subscription')
        ->middleware('can:subscription.view-own')
        ->name('subscription.show');

    // Payment result page (owner of the payment, or staff who can view payments).
    Route::get('payments/{cartId}/go', PaymentRedirectController::class)->name('payments.go');
    Route::livewire('payments/{cartId}', 'pages::payments.result')->name('payments.result');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::livewire('roles', 'pages::admin.roles')
            ->middleware('can:roles.manage')
            ->name('roles');

        Route::livewire('users', 'pages::admin.users')
            ->middleware('can:users.manage')
            ->name('users');

        Route::livewire('departments', 'pages::admin.departments')
            ->middleware('can:departments.manage')
            ->name('departments');

        Route::livewire('customers', 'pages::admin.customers')
            ->middleware('can:customers.view')
            ->name('customers');

        Route::livewire('customers/{customer}', 'pages::admin.customer-show')
            ->middleware('can:customers.view')
            ->name('customers.show');

        Route::livewire('franchisees/{franchisee}', 'pages::admin.franchisee-show')
            ->middleware('can:franchisees.view')
            ->name('franchisees.show');

        Route::livewire('price-list', 'pages::admin.price-list')
            ->middleware('can:sales.settings')
            ->name('price-list');

        Route::livewire('franchisees', 'pages::admin.franchisees')
            ->middleware('can:franchisees.view')
            ->name('franchisees');

        Route::livewire('plans', 'pages::admin.plans')
            ->middleware('can:plans.manage')
            ->name('plans');

        Route::livewire('sales-companies', 'pages::admin.sales-companies')
            ->middleware('can:sales.settings')
            ->name('sales-companies');

        Route::livewire('vendors', 'pages::admin.vendors')
            ->middleware('can:vendors.manage')
            ->name('vendors');

        Route::livewire('payments', 'pages::admin.payments')
            ->middleware('can:payments.view')
            ->name('payments');
    });
});

require __DIR__.'/settings.php';
