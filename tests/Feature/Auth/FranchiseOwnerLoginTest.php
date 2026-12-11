<?php

namespace Tests\Feature\Auth;

use App\Models\Franchisee;
use App\Models\User;
use App\Notifications\FranchiseOwnerWelcome;
use App\Services\Franchisees\OwnerAccountException;
use App\Services\Franchisees\OwnerAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;
use Tests\TestCase;

class FranchiseOwnerLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('lbmis:sync-permissions')->assertSuccessful();
        Notification::fake();
    }

    public function test_registering_a_franchisee_creates_the_owner_login_and_emails_a_set_password_link(): void
    {
        Livewire::actingAs(User::factory()->role('admin')->create())->test('pages::admin.franchisees')
            ->call('edit')
            ->set('company_name', 'Bersih Maju Sdn Bhd')
            ->set('registration_no', '202301012345 (1234567-A)')
            ->set('contact_name', 'Aminah Yusof')
            ->set('email', 'Aminah@Example.com')
            ->call('save')
            ->assertHasNoErrors();

        $franchisee = Franchisee::query()->where('company_name', 'Bersih Maju Sdn Bhd')->firstOrFail();
        $owner = User::query()->where('franchisee_id', $franchisee->id)->firstOrFail();

        $this->assertSame('aminah@example.com', $owner->email);
        $this->assertSame('2023010123451234567A', $owner->username);
        $this->assertSame('Aminah Yusof', $owner->name);
        $this->assertTrue($owner->isFranchiseOwner());
        $this->assertNotNull($owner->email_verified_at);

        Notification::assertSentTo($owner, FranchiseOwnerWelcome::class, function (FranchiseOwnerWelcome $notification) use ($owner) {
            $mail = $notification->toMail($owner);

            return Password::broker()->tokenExists($owner, $notification->token)
                && str_contains((string) $mail->actionUrl, $notification->token);
        });
    }

    public function test_new_franchisee_needs_an_ssm_number_and_email(): void
    {
        Livewire::actingAs(User::factory()->role('admin')->create())->test('pages::admin.franchisees')
            ->call('edit')
            ->set('company_name', 'No Details Sdn Bhd')
            ->call('save')
            ->assertHasErrors(['registration_no', 'email']);
    }

    public function test_owner_signs_in_with_the_ssm_number_written_any_way_or_the_email(): void
    {
        $owner = User::factory()->franchiseOwner()->create(['username' => '2023010123451234567A']);

        foreach (['202301012345 (1234567-A)', '2023 0101 2345 1234567a', $owner->email] as $login) {
            $this->post(route('login.store'), ['email' => $login, 'password' => 'password'])
                ->assertSessionHasNoErrors();
            $this->assertAuthenticatedAs($owner);
            $this->post(route('logout'));
        }

        $this->post(route('login.store'), ['email' => '999999999999', 'password' => 'password']);
        $this->assertGuest();
    }

    public function test_deactivated_owner_cannot_sign_in_with_the_ssm_number(): void
    {
        User::factory()->franchiseOwner()->inactive()->create(['username' => '202301012345']);

        $this->post(route('login.store'), ['email' => '202301012345', 'password' => 'password']);

        $this->assertGuest();
    }

    public function test_send_login_again_reuses_the_existing_owner(): void
    {
        $franchisee = Franchisee::factory()->create(['registration_no' => '202301099999']);
        $accounts = app(OwnerAccounts::class);

        $first = $accounts->createAndInvite($franchisee);
        $second = $accounts->createAndInvite($franchisee);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, User::query()->where('franchisee_id', $franchisee->id)->count());
        Notification::assertSentToTimes($first, FranchiseOwnerWelcome::class, 2);
    }

    public function test_an_email_already_used_by_another_user_is_refused(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);
        $franchisee = Franchisee::factory()->create(['email' => 'taken@example.com']);

        $this->expectException(OwnerAccountException::class);
        app(OwnerAccounts::class)->createAndInvite($franchisee);
    }

    public function test_changing_the_ssm_number_changes_the_owner_login_id(): void
    {
        $franchisee = Franchisee::factory()->create(['registration_no' => '202301011111']);
        $owner = app(OwnerAccounts::class)->createAndInvite($franchisee);

        Livewire::actingAs(User::factory()->role('admin')->create())->test('pages::admin.franchisees')
            ->call('edit', $franchisee->id)
            ->set('registration_no', '202301022222')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('202301022222', $owner->fresh()?->username);
    }
}
