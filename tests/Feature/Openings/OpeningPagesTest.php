<?php

namespace Tests\Feature\Openings;

use App\Enums\OutletStage;
use App\Enums\TaskStatus;
use App\Models\Department;
use App\Models\Franchisee;
use App\Models\Opening;
use App\Models\OpeningTask;
use App\Models\Outlet;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Openings\OpeningWorkflow;
use Database\Seeders\OpeningTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class OpeningPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private Franchisee $franchisee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('lbmis:sync-permissions')->assertSuccessful();
        $this->seed(OpeningTemplateSeeder::class);
        Storage::fake('documents');

        $this->manager = User::factory()->role('manager')->create();
        $this->franchisee = Franchisee::factory()->create();
    }

    private function department(string $code): int
    {
        return Department::query()->where('code', $code)->valueOrFail('id');
    }

    private function startOpening(?Franchisee $franchisee = null): Opening
    {
        $factory = Outlet::factory()->state(['stage' => OutletStage::Pipeline, 'opened_at' => null]);
        $outlet = ($franchisee !== null ? $factory->franchise($franchisee) : $factory)->create();

        return app(OpeningWorkflow::class)->start($outlet, $this->manager);
    }

    private function task(Opening $opening, string $code): OpeningTask
    {
        return $opening->tasks()->where('code', $code)->firstOrFail();
    }

    public function test_pages_open_for_every_role_that_can_view_openings(): void
    {
        $opening = $this->startOpening($this->franchisee);
        $owner = User::factory()->franchiseOwner($this->franchisee)->create();
        $staff = User::factory()->role('staff')->create();
        $staff->assignedOutlets()->attach($opening->outlet_id);

        foreach ([$this->manager, $owner, $staff, User::factory()->role('admin-staff')->create()] as $user) {
            $this->actingAs($user)->get(route('openings.index'))->assertOk()->assertSee($opening->outlet->code);
            $this->actingAs($user)->get(route('openings.show', $opening))->assertOk();
            $this->actingAs($user)->get(route('tasks.mine'))->assertOk();
        }
    }

    public function test_users_cannot_open_an_opening_of_an_outlet_they_cannot_see(): void
    {
        $opening = $this->startOpening($this->franchisee);
        $otherOwner = User::factory()->franchiseOwner()->create();
        $staff = User::factory()->role('staff')->create();

        $this->actingAs($otherOwner)->get(route('openings.show', $opening))->assertNotFound();
        $this->actingAs($staff)->get(route('openings.show', $opening))->assertNotFound();
        $this->actingAs($otherOwner)->get(route('openings.index'))->assertOk()->assertDontSee($opening->outlet->code);
    }

    public function test_manager_starts_an_opening_from_the_board(): void
    {
        $outlet = Outlet::factory()->create(['stage' => OutletStage::Pipeline, 'opened_at' => null]);

        Livewire::actingAs($this->manager)->test('pages::openings.index')
            ->set('target_open_date', now()->addMonths(3)->toDateString())
            ->call('start', $outlet->id)
            ->assertHasNoErrors()
            ->assertRedirect();

        $opening = Opening::query()->where('outlet_id', $outlet->id)->firstOrFail();
        $this->assertSame(now()->addMonths(3)->toDateString(), $opening->target_open_date?->toDateString());
        $this->assertSame(OutletStage::Opening, $outlet->fresh()?->stage);
    }

    public function test_staff_cannot_start_an_opening(): void
    {
        $outlet = Outlet::factory()->create(['stage' => OutletStage::Pipeline]);
        $staff = User::factory()->role('staff')->create();
        $staff->assignedOutlets()->attach($outlet);

        Livewire::actingAs($staff)->test('pages::openings.index')
            ->call('start', $outlet->id)
            ->assertForbidden();
    }

    public function test_admin_starts_an_opening_from_the_outlets_page(): void
    {
        $outlet = Outlet::factory()->create(['stage' => OutletStage::Pipeline, 'opened_at' => null]);

        Livewire::actingAs(User::factory()->role('admin')->create())->test('pages::outlets.index')
            ->assertSee('Start opening')
            ->call('startOpening', $outlet->id)
            ->assertRedirect();

        $this->assertNotNull($outlet->fresh()?->opening);
        $this->assertSame(OutletStage::Opening, $outlet->fresh()?->stage);
    }

    public function test_department_completes_a_task_with_a_photo_on_the_opening_page(): void
    {
        $opening = $this->startOpening();
        $opening->tasks()->where('code', '!=', 'renovation')->update(['status' => TaskStatus::Done]);
        app(OpeningWorkflow::class)->refresh($opening);
        $renovation = $this->task($opening, 'renovation');
        $project = User::factory()->role('admin-staff')->create(['department_id' => $this->department('PROJ')]);

        Livewire::actingAs($project)->test('pages::openings.show', ['opening' => $opening])
            ->call('openFinish', $renovation->id)
            ->assertSet('mode', 'complete')
            ->set('files', [UploadedFile::fake()->image('done.jpg')])
            ->set('notes', 'Renovation handed over')
            ->call('finish')
            ->assertHasNoErrors();

        $renovation->refresh();
        $this->assertSame(TaskStatus::Done, $renovation->status);
        $this->assertSame($project->id, $renovation->completed_by);
        $this->assertCount(1, $renovation->files);
    }

    public function test_other_departments_cannot_complete_the_task(): void
    {
        $opening = $this->startOpening();
        app(OpeningWorkflow::class)->approve($this->task($opening, 'site-approval'), $this->manager);
        $it = User::factory()->role('admin-staff')->create(['department_id' => $this->department('IT')]);

        Livewire::actingAs($it)->test('pages::openings.show', ['opening' => $opening])
            ->call('openFinish', $this->task($opening, 'tenancy')->id)
            ->assertForbidden();
    }

    public function test_task_can_be_given_to_a_vendor(): void
    {
        $opening = $this->startOpening();
        $vendor = Vendor::factory()->create();
        $task = $this->task($opening, 'renovation');

        Livewire::actingAs($this->manager)->test('pages::openings.show', ['opening' => $opening])
            ->call('openAssign', $task->id)
            ->set('vendor_id', (string) $vendor->id)
            ->call('assign')
            ->assertHasNoErrors();

        $this->assertSame($vendor->id, $task->fresh()?->vendor_id);
    }

    public function test_my_tasks_shows_my_departments_open_work_only(): void
    {
        $opening = $this->startOpening();
        app(OpeningWorkflow::class)->approve($this->task($opening, 'site-approval'), $this->manager);
        $admin = User::factory()->role('admin-staff')->create(['department_id' => $this->department('ADMIN')]);
        $it = User::factory()->role('admin-staff')->create(['department_id' => $this->department('IT')]);

        $this->actingAs($admin)->get(route('tasks.mine'))->assertSee('Sign the tenancy agreement');
        $this->actingAs($it)->get(route('tasks.mine'))->assertDontSee('Sign the tenancy agreement');
    }

    public function test_evidence_files_are_only_served_to_people_who_can_see_the_outlet(): void
    {
        $opening = $this->startOpening($this->franchisee);
        $owner = User::factory()->franchiseOwner($this->franchisee)->create();
        $opening->tasks()->whereNotIn('code', ['owner-tenancy'])->update(['status' => TaskStatus::Done]);
        app(OpeningWorkflow::class)->refresh($opening);
        app(OpeningWorkflow::class)->submit($this->task($opening, 'owner-tenancy'), $owner, null, null, [UploadedFile::fake()->image('tenancy.jpg')]);
        $file = $this->task($opening, 'owner-tenancy')->files()->firstOrFail();

        $this->actingAs($owner)->get(route('openings.files.show', $file))->assertOk();
        $this->actingAs($this->manager)->get(route('openings.files.show', $file))->assertOk();
        $this->actingAs(User::factory()->franchiseOwner()->create())->get(route('openings.files.show', $file))->assertNotFound();
    }

    public function test_project_records_machines_on_the_opening_page(): void
    {
        $opening = $this->startOpening($this->franchisee);
        $project = User::factory()->role('admin-staff')->create(['department_id' => $this->department('PROJ')]);

        Livewire::actingAs($project)->test('pages::openings.show', ['opening' => $opening])
            ->call('openMachine')
            ->set('category', 'dryer')
            ->set('model', 'Stack Dryer 15KG')
            ->set('serial_no', 'sd-001')
            ->set('is_stacked', true)
            ->call('saveMachine')
            ->assertHasNoErrors();

        $machine = $opening->outlet->machines()->firstOrFail();
        $this->assertSame('SD-001', $machine->serial_no);
        $this->assertSame(2, $opening->outlet->brandingUnits());
    }

    public function test_admin_manages_vendors(): void
    {
        Livewire::actingAs(User::factory()->role('admin')->create())->test('pages::admin.vendors')
            ->call('create')
            ->set('name', 'Ah Seng Renovation')
            ->set('trade', 'Renovation')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('vendors', ['name' => 'Ah Seng Renovation', 'trade' => 'Renovation']);
        $this->actingAs(User::factory()->role('staff')->create())->get(route('admin.vendors'))->assertForbidden();
    }
}
