<?php

namespace Tests\Feature\Customers;

use App\Models\Customer;
use App\Models\Franchisee;
use App\Models\Outlet;
use App\Models\User;
use App\Notifications\CustomerWelcome;
use App\Services\Customers\CustomerAccounts;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerTest extends TestCase
{
    use RefreshDatabase;

    private User $sales;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('lbmis:sync-permissions')->assertSuccessful();
        Notification::fake();
        Storage::fake('documents');
        $this->sales = User::factory()->role('admin-staff')->create();
    }

    private function codes(User $user): array
    {
        return Outlet::query()->visibleTo($user)->orderBy('code')->pluck('code')->all();
    }

    public function test_customer_signs_up_and_waits_for_verification(): void
    {
        Livewire::test('pages::auth.customer-register')
            ->set('name', 'Ahmad Faiz')
            ->set('email', 'Ahmad@Example.com')
            ->set('phone', '012-1112222')
            ->set('password', 'a-Strong-password-123')
            ->set('password_confirmation', 'a-Strong-password-123')
            ->call('register')
            ->assertHasNoErrors()
            ->assertRedirect(route('customer.profile'));

        $user = User::query()->where('email', 'ahmad@example.com')->firstOrFail();
        $this->assertTrue($user->isFranchiseOwner());
        $this->assertSame(Customer::PENDING, $user->customer?->status);
        $this->assertAuthenticatedAs($user);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_pending_customers_and_pending_franchisees_see_no_outlets_until_verified(): void
    {
        $franchisee = Franchisee::factory()->pending()->create();
        Outlet::factory()->franchise($franchisee)->create(['code' => 'F001']);
        $user = app(CustomerAccounts::class)->signUp('Ahmad', 'ahmad@example.com', '0121112222', 'a-Strong-password-123');
        $user->markEmailAsVerified();
        $customer = $user->customer()->firstOrFail();
        app(CustomerAccounts::class)->link($customer, $franchisee, 'owner', true);
        $accounts = app(CustomerAccounts::class);

        $this->assertSame([], $this->codes($user->fresh() ?? $user));

        $accounts->verify($customer, $this->sales);
        $this->assertSame([], $this->codes($user->fresh() ?? $user), 'The franchisee is still pending.');

        $accounts->verifyFranchisee($franchisee, $this->sales);
        $fresh = $user->fresh() ?? $user;
        $this->assertSame(['F001'], $this->codes($fresh));
        $this->assertSame($franchisee->id, $fresh->franchisee_id);
    }

    public function test_one_customer_with_several_franchisees_and_one_franchisee_with_several_customers(): void
    {
        $first = Franchisee::factory()->create();
        $second = Franchisee::factory()->create();
        Outlet::factory()->franchise($first)->create(['code' => 'A001']);
        Outlet::factory()->franchise($second)->create(['code' => 'B001']);
        Outlet::factory()->franchise(Franchisee::factory()->create())->create(['code' => 'C001']);

        $owner = User::factory()->franchiseOwner($first)->create();
        app(CustomerAccounts::class)->link($owner->customer()->firstOrFail(), $second, 'director');

        $partner = User::factory()->franchiseOwner($second)->create();

        $this->assertSame(['A001', 'B001'], $this->codes($owner));
        $this->assertSame(['B001'], $this->codes($partner));
        $this->assertSame(2, $second->customers()->count());
    }

    public function test_staff_create_a_customer_and_send_their_login(): void
    {
        Livewire::actingAs($this->sales)->test('pages::admin.customers')
            ->call('create')
            ->set('name', 'Lim Mei Ling')
            ->set('id_number', '850505-10-1234')
            ->set('email', 'Mei@Example.com')
            ->set('phone', '012-3456789')
            ->call('save')
            ->assertHasNoErrors();

        $customer = Customer::query()->where('id_number', '850505-10-1234')->firstOrFail();
        $this->assertTrue($customer->isVerified());
        $user = $customer->user;
        $this->assertNotNull($user);
        $this->assertSame('mei@example.com', $user->email);
        $this->assertTrue($user->isFranchiseOwner());

        Notification::assertSentTo($user, CustomerWelcome::class, fn (CustomerWelcome $n) => Password::broker()->tokenExists($user, $n->token));
    }

    public function test_customers_sign_in_with_their_email(): void
    {
        $owner = User::factory()->franchiseOwner()->create(['email' => 'owner@example.com']);

        $this->post(route('login.store'), ['email' => 'owner@example.com', 'password' => 'password'])->assertSessionHasNoErrors();

        $this->assertAuthenticatedAs($owner);
    }

    public function test_customer_adds_their_company_which_waits_for_verification(): void
    {
        $owner = User::factory()->franchiseOwner()->create();

        Livewire::actingAs($owner)->test('pages::customer.profile')
            ->call('newFranchisee')
            ->set('company_name', 'Bersih Koperasi Berhad')
            ->set('entity_type', 'cooperative')
            ->assertSet('entity_subtype', 'koperasi')
            ->set('registration_no', 'SKM-12345')
            ->set('position', 'director')
            ->call('saveFranchisee')
            ->assertHasNoErrors();

        $franchisee = Franchisee::query()->where('company_name', 'Bersih Koperasi Berhad')->firstOrFail();
        $this->assertSame(Franchisee::PENDING, $franchisee->status);
        $this->assertSame('SKM ID', $franchisee->idLabel());
        $this->assertSame('director', $owner->customer()->firstOrFail()->franchisees()->where('franchisees.id', $franchisee->id)->firstOrFail()->getRelationValue('pivot')->position);
    }

    public function test_entity_kind_must_match_its_type(): void
    {
        Livewire::actingAs(User::factory()->role('admin')->create())->test('pages::admin.franchisees')
            ->call('edit')
            ->set('company_name', 'Kedai Dobi Ali')
            ->set('entity_type', 'business')
            ->set('entity_subtype', 'sdn_bhd')
            ->set('registration_no', '202203012345')
            ->call('save')
            ->assertHasErrors(['entity_subtype']);
    }

    public function test_ic_and_ssm_documents_are_private(): void
    {
        $owner = User::factory()->franchiseOwner()->create();

        Livewire::actingAs($owner)->test('pages::customer.profile')
            ->set('idFront', UploadedFile::fake()->image('front.jpg'))
            ->set('idBack', UploadedFile::fake()->image('back.jpg'))
            ->call('uploadId')
            ->assertHasNoErrors();

        $front = $owner->customer()->firstOrFail()->documents()->where('kind', 'id_front')->firstOrFail();

        $this->actingAs($owner)->get(route('documents.show', $front))->assertOk();
        $this->actingAs($this->sales)->get(route('documents.show', $front))->assertOk();
        $this->actingAs(User::factory()->franchiseOwner()->create())->get(route('documents.show', $front))->assertNotFound();
    }

    public function test_pages_for_customers_and_staff(): void
    {
        $owner = User::factory()->franchiseOwner()->create();

        $this->actingAs($owner)->get(route('customer.profile'))->assertOk();
        $this->actingAs($owner)->get(route('admin.customers'))->assertForbidden();
        $this->actingAs($this->sales)->get(route('admin.customers'))->assertOk();
        $this->actingAs($this->sales)->get(route('admin.customers.show', $owner->customer()->firstOrFail()))->assertOk();
        $this->actingAs($this->sales)->get(route('admin.franchisees.show', Franchisee::factory()->create()))->assertOk();
        $this->actingAs($this->sales)->get(route('customer.profile'))->assertForbidden();
    }
}
