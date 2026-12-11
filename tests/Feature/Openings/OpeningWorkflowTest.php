<?php

namespace Tests\Feature\Openings;

use App\Enums\OpeningStatus;
use App\Enums\OutletStage;
use App\Enums\TaskStatus;
use App\Models\Department;
use App\Models\Franchisee;
use App\Models\Machine;
use App\Models\Opening;
use App\Models\OpeningTask;
use App\Models\OpeningTemplate;
use App\Models\Outlet;
use App\Models\User;
use App\Services\Openings\OpeningException;
use App\Services\Openings\OpeningWorkflow;
use App\Services\Openings\TaskPermissions;
use Database\Seeders\OpeningTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OpeningWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private OpeningWorkflow $workflow;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('lbmis:sync-permissions')->assertSuccessful();
        $this->seed(OpeningTemplateSeeder::class);
        Storage::fake('documents');

        $this->workflow = app(OpeningWorkflow::class);
        $this->manager = User::factory()->role('manager')->create(['department_id' => $this->department('MGMT')]);
    }

    private function department(string $code): int
    {
        return Department::query()->where('code', $code)->valueOrFail('id');
    }

    private function staffOf(string $code, string $role = 'admin-staff'): User
    {
        return User::factory()->role($role)->create(['department_id' => $this->department($code)]);
    }

    private function plannedOutlet(?Franchisee $franchisee = null): Outlet
    {
        $factory = Outlet::factory()->state(['stage' => OutletStage::Pipeline, 'opened_at' => null]);

        return ($franchisee !== null ? $factory->franchise($franchisee) : $factory)->create();
    }

    private function task(Opening $opening, string $code): OpeningTask
    {
        return $opening->tasks()->where('code', $code)->firstOrFail();
    }

    /**
     * Marks tasks finished without the evidence checks, to get an opening to a later stage quickly.
     *
     * @param  list<string>  $except
     */
    private function finishEverything(Opening $opening, array $except): void
    {
        $opening->tasks()->whereNotIn('code', $except)->update(['status' => TaskStatus::Done, 'completed_at' => now()]);
        $this->workflow->refresh($opening);
    }

    public function test_seeder_builds_both_templates_and_never_overwrites_them(): void
    {
        $corporate = OpeningTemplate::query()->where('code', OpeningTemplate::CORPORATE)->firstOrFail();
        $franchise = OpeningTemplate::query()->where('code', OpeningTemplate::FRANCHISE)->firstOrFail();

        $this->assertGreaterThan(20, $corporate->tasks()->count());
        $this->assertGreaterThan(20, $franchise->tasks()->count());

        $corporate->tasks()->where('code', 'renovation')->update(['duration_days' => 45]);
        $this->seed(OpeningTemplateSeeder::class);

        $this->assertSame(45, $corporate->tasks()->where('code', 'renovation')->value('duration_days'));
        $this->assertSame(2, OpeningTemplate::query()->count());
    }

    public function test_starting_a_corporate_opening_copies_w1_and_opens_only_the_first_step(): void
    {
        $outlet = $this->plannedOutlet();

        $opening = $this->workflow->start($outlet, $this->manager);

        $this->assertSame(OpeningTemplate::CORPORATE, $opening->template->code);
        $this->assertSame(OutletStage::Opening, $outlet->fresh()?->stage);
        $this->assertSame(['site-approval'], $opening->tasks()->where('status', TaskStatus::Open)->pluck('code')->all());
        $this->assertSame(0, $opening->progress());
    }

    public function test_franchise_outlets_get_the_w2_checklist(): void
    {
        $opening = $this->workflow->start($this->plannedOutlet(Franchisee::factory()->create()), $this->manager);

        $this->assertSame(OpeningTemplate::FRANCHISE, $opening->template->code);
        $this->assertSame(['tr-form'], $opening->tasks()->where('status', TaskStatus::Open)->pluck('code')->all());
    }

    public function test_only_planned_outlets_without_an_opening_can_start(): void
    {
        $outlet = $this->plannedOutlet();
        $this->workflow->start($outlet, $this->manager);

        $this->expectException(OpeningException::class);
        $this->workflow->start($outlet->fresh() ?? $outlet, $this->manager);
    }

    public function test_finishing_a_task_opens_the_tasks_that_wait_for_it_with_due_dates(): void
    {
        $opening = $this->workflow->start($this->plannedOutlet(), $this->manager);

        $this->workflow->approve($this->task($opening, 'site-approval'), $this->manager);

        $tenancy = $this->task($opening, 'tenancy');
        $this->assertSame(TaskStatus::Open, $tenancy->status);
        $this->assertSame(today()->addDays(14)->toDateString(), $tenancy->due_date?->toDateString());
        // Renovation waits for the keys, which wait for the tenancy.
        $this->assertSame(TaskStatus::Waiting, $this->task($opening, 'keys-handover')->status);
        $this->assertSame(TaskStatus::Waiting, $this->task($opening, 'renovation')->status);
    }

    public function test_a_task_needs_its_evidence_and_reference_before_it_is_done(): void
    {
        $opening = $this->workflow->start($this->plannedOutlet(), $this->manager);
        $this->workflow->approve($this->task($opening, 'site-approval'), $this->manager);
        $admin = $this->staffOf('ADMIN');
        $finance = $this->staffOf('FIN');

        try {
            $this->workflow->complete($this->task($opening, 'tenancy'), $admin, null, null);
            $this->fail('A document should be required.');
        } catch (OpeningException) {
            $this->assertSame(TaskStatus::Open, $this->task($opening, 'tenancy')->status);
        }

        $this->workflow->complete($this->task($opening, 'tenancy'), $admin, null, null, [UploadedFile::fake()->create('tenancy.pdf', 200, 'application/pdf')]);
        $tenancy = $this->task($opening, 'tenancy');
        $this->assertSame(TaskStatus::Done, $tenancy->status);
        Storage::disk('documents')->assertExists($tenancy->files()->firstOrFail()->path);
        $this->assertSame(TaskStatus::Open, $this->task($opening, 'keys-handover')->status);

        $this->expectException(OpeningException::class);
        $this->workflow->complete($this->task($opening, 'debtor-account'), $finance, null, '');
    }

    public function test_franchise_owner_uploads_and_admin_accepts_or_rejects(): void
    {
        $franchisee = Franchisee::factory()->create();
        $owner = User::factory()->franchiseOwner($franchisee)->create();
        $admin = $this->staffOf('ADMIN');
        $opening = $this->workflow->start($this->plannedOutlet($franchisee), $this->manager);
        $this->finishEverything($opening, ['owner-tenancy', 'owner-bomba']);

        $permissions = app(TaskPermissions::class);
        $tenancy = $this->task($opening, 'owner-tenancy');
        $this->assertTrue($permissions->canSubmit($owner, $tenancy));
        $this->assertFalse($permissions->canWork($owner, $tenancy));

        $this->workflow->submit($tenancy, $owner, null, null, [UploadedFile::fake()->image('tenancy.jpg')]);
        $this->assertSame(TaskStatus::Submitted, $this->task($opening, 'owner-tenancy')->status);
        $this->assertTrue($permissions->canWork($admin, $this->task($opening, 'owner-tenancy')));

        $this->workflow->reject($this->task($opening, 'owner-tenancy'), 'The stamp page is missing.');
        $rejected = $this->task($opening, 'owner-tenancy');
        $this->assertSame(TaskStatus::Open, $rejected->status);
        $this->assertSame('The stamp page is missing.', $rejected->return_reason);

        $this->workflow->submit($rejected, $owner, null, null, [UploadedFile::fake()->image('stamped.jpg')]);
        $this->workflow->accept($this->task($opening, 'owner-tenancy'), $admin);
        $this->assertSame(TaskStatus::Done, $this->task($opening, 'owner-tenancy')->status);
    }

    public function test_failed_audit_sends_tasks_back_and_passing_audit_then_go_live_opens_the_outlet(): void
    {
        $outlet = $this->plannedOutlet();
        $auditor = $this->staffOf('AUDIT');
        $opening = $this->workflow->start($outlet, $this->manager);
        $this->finishEverything($opening, ['pre-opening-audit', 'go-live', 'grand-opening']);

        $audit = $this->task($opening, 'pre-opening-audit');
        $this->assertSame(TaskStatus::Open, $audit->status);

        $signboard = $this->task($opening, 'signboard');
        $this->workflow->recordAudit($audit, $auditor, false, 'Signboard lights not working', [$signboard->id]);

        $this->assertSame(TaskStatus::Open, $this->task($opening, 'signboard')->status);
        $this->assertStringContainsString('Signboard lights', (string) $this->task($opening, 'signboard')->return_reason);
        $this->assertSame(TaskStatus::Waiting, $this->task($opening, 'pre-opening-audit')->status);
        // Work already finished after it (the opening-soon blast) is not undone.
        $this->assertSame(TaskStatus::Done, $this->task($opening, 'opening-soon')->status);

        $branding = $this->staffOf('BRAND');
        $this->workflow->complete($this->task($opening, 'signboard'), $branding, 'Fixed', null, [UploadedFile::fake()->image('sign.jpg')]);
        $this->assertSame(TaskStatus::Open, $this->task($opening, 'pre-opening-audit')->status);

        $this->workflow->recordAudit($this->task($opening, 'pre-opening-audit'), $auditor, true, null, [], [UploadedFile::fake()->image('audit.jpg')]);
        $this->assertSame('pass', $this->task($opening, 'pre-opening-audit')->audit_result);

        $this->workflow->approve($this->task($opening, 'go-live'), $this->manager);

        $this->assertSame(OpeningStatus::Live, $opening->fresh()?->status);
        $this->assertSame(OutletStage::Operating, $outlet->fresh()?->stage);
        $this->assertNotNull($outlet->fresh()?->opened_at);
        $this->assertSame(TaskStatus::Open, $this->task($opening, 'grand-opening')->status);
    }

    public function test_only_the_tasks_department_or_its_assignee_can_work_on_it(): void
    {
        $opening = $this->workflow->start($this->plannedOutlet(), $this->manager);
        $this->workflow->approve($this->task($opening, 'site-approval'), $this->manager);
        $tenancy = $this->task($opening, 'tenancy');
        $permissions = app(TaskPermissions::class);

        $this->assertTrue($permissions->canWork($this->staffOf('ADMIN'), $tenancy));
        $this->assertFalse($permissions->canWork($this->staffOf('IT'), $tenancy));

        $project = $this->staffOf('PROJ');
        $tenancy->update(['assignee_id' => $project->id]);
        $this->assertTrue($permissions->canWork($project, $tenancy->fresh() ?? $tenancy));

        // Approvals need openings.approve, which admin staff don't have.
        $this->assertFalse($permissions->canApprove($this->staffOf('MGMT'), $this->task($opening, 'go-live')));
        $this->assertTrue($permissions->canApprove($this->manager, $this->task($opening, 'go-live')));
    }

    public function test_skipped_tasks_count_as_finished(): void
    {
        $opening = $this->workflow->start($this->plannedOutlet(), $this->manager);
        $this->finishEverything($opening, ['vending-install', 'vending-setup', 'pre-opening-audit', 'go-live', 'grand-opening']);

        $this->workflow->skip($this->task($opening, 'vending-install'), $this->manager, 'No vending at this outlet');
        $this->assertSame(TaskStatus::Open, $this->task($opening, 'vending-setup')->status);

        $this->workflow->skip($this->task($opening, 'vending-setup'), $this->manager, 'No vending at this outlet');
        $this->assertSame(TaskStatus::Open, $this->task($opening, 'pre-opening-audit')->status);

        $this->expectException(OpeningException::class);
        $this->workflow->skip($this->task($opening, 'go-live'), $this->manager, 'no');
    }

    public function test_finance_debtor_code_is_saved_on_the_outlet_and_must_be_unique(): void
    {
        $franchisee = Franchisee::factory()->create();
        Outlet::factory()->franchise($franchisee)->create(['debtor_code' => '300-L001']);
        $outlet = $this->plannedOutlet($franchisee);
        $opening = $this->workflow->start($outlet, $this->manager);
        $finance = $this->staffOf('FIN');
        $this->workflow->complete($this->task($opening, 'tr-form'), $this->staffOf('SALES'), null, 'TR-0001',
            [UploadedFile::fake()->create('tr.pdf', 100, 'application/pdf')]);

        try {
            $this->workflow->complete($this->task($opening, 'debtor-account'), $finance, null, '300-l001');
            $this->fail('A debtor code used by another outlet should be refused.');
        } catch (OpeningException) {
            $this->assertSame(TaskStatus::Open, $this->task($opening, 'debtor-account')->status);
        }

        $this->workflow->complete($this->task($opening, 'debtor-account'), $finance, null, ' 300-l002 ');

        // Same franchisee, a separate debtor account per outlet.
        $this->assertSame('300-L002', $outlet->fresh()?->debtor_code);
    }

    public function test_stacked_machines_count_twice_for_the_branding_fee(): void
    {
        $outlet = Outlet::factory()->create();
        Machine::factory()->count(2)->create(['outlet_id' => $outlet->id]);
        Machine::factory()->stackedDryer()->create(['outlet_id' => $outlet->id]);
        Machine::factory()->create(['outlet_id' => $outlet->id, 'category' => 'token_changer']);
        Machine::factory()->create(['outlet_id' => $outlet->id, 'is_active' => false]);

        $this->assertSame(4, $outlet->brandingUnits());
    }
}
