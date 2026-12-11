<?php

namespace Tests\Feature\Admin;

use App\Models\Outlet;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('lbmis:sync-permissions')->assertSuccessful();
        $this->admin = User::factory()->role('admin')->create();
    }

    public function test_system_admin_creates_a_role_and_its_users_get_those_permissions(): void
    {
        Livewire::actingAs($this->admin)->test('pages::admin.roles')
            ->call('create')
            ->set('label', 'Area manager')
            ->set('outlet_scope', 'assigned')
            ->set('granted', ['outlets.view', 'openings.view', 'openings.work'])
            ->call('save')
            ->assertHasNoErrors();

        $role = Role::query()->where('name', 'area-manager')->firstOrFail();
        $this->assertFalse($role->is_system);
        $this->assertSame('assigned', $role->outlet_scope);

        $user = User::factory()->create();
        $user->assignRole($role);
        $assigned = Outlet::factory()->create();
        Outlet::factory()->create();
        $user->assignedOutlets()->attach($assigned);

        $this->assertSame('Area manager', $user->roleLabel());
        $this->assertTrue($user->can('openings.work'));
        $this->assertFalse($user->can('users.manage'));
        $this->assertSame([$assigned->id], Outlet::query()->visibleTo($user)->pluck('id')->all());
    }

    public function test_system_admin_changes_a_built_in_role_and_a_deploy_keeps_the_change(): void
    {
        $manager = Role::findByName('manager');

        Livewire::actingAs($this->admin)->test('pages::admin.roles')
            ->call('edit', $manager->id)
            ->set('granted', ['outlets.view'])
            ->call('save')
            ->assertHasNoErrors();

        $this->artisan('lbmis:sync-permissions')->assertSuccessful();

        $this->assertSame(['outlets.view'], Role::findByName('manager')->permissions()->pluck('name')->all());
    }

    public function test_system_admin_role_cannot_be_edited_and_always_has_everything(): void
    {
        $admin = Role::findByName('admin');

        Livewire::actingAs($this->admin)->test('pages::admin.roles')
            ->call('edit', $admin->id)
            ->assertForbidden();

        $admin->syncPermissions([]);
        $this->artisan('lbmis:sync-permissions')->assertSuccessful();

        $this->assertSame(count((array) config('lbmis.permissions')), Role::findByName('admin')->permissions()->count());
        $this->assertSame('System admin', $this->admin->roleLabel());
    }

    public function test_only_unused_custom_roles_can_be_deleted(): void
    {
        $custom = Role::query()->create(['name' => 'temp', 'guard_name' => 'web', 'label' => 'Temp', 'outlet_scope' => 'all']);
        User::factory()->create()->assignRole($custom);

        $page = Livewire::actingAs($this->admin)->test('pages::admin.roles');

        $page->call('delete', Role::findByName('staff')->id);
        $page->call('delete', $custom->id);
        $this->assertNotNull(Role::query()->find(Role::findByName('staff')->id));
        $this->assertNotNull(Role::query()->find($custom->id));

        User::role('temp')->each(fn (User $user) => $user->syncRoles([]));
        $page->call('delete', $custom->id);
        $this->assertNull(Role::query()->find($custom->id));
    }

    public function test_only_the_system_admin_opens_the_roles_page(): void
    {
        $this->actingAs($this->admin)->get(route('admin.roles'))->assertOk()->assertSee('System admin');
        $this->actingAs(User::factory()->role('manager')->create())->get(route('admin.roles'))->assertForbidden();
    }
}
