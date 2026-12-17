<?php

namespace App\Services\Openings;

use App\Enums\OpeningStatus;
use App\Enums\OutletStage;
use App\Enums\SalesOrderStatus;
use App\Enums\TaskKind;
use App\Enums\TaskOwner;
use App\Enums\TaskStatus;
use App\Models\Opening;
use App\Models\OpeningTask;
use App\Models\OpeningTemplate;
use App\Models\Outlet;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Vendor;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Runs an outlet opening (URS W1, W2): copies the template's tasks, opens each task once the
 * tasks it depends on are finished, and moves the outlet to Open at go-live.
 *
 * Callers check permissions with TaskPermissions first; this class checks the task's state.
 */
class OpeningWorkflow
{
    public function start(Outlet $outlet, User $by, ?CarbonImmutable $targetOpenDate = null): Opening
    {
        if ($outlet->opening()->exists()) {
            throw new OpeningException(__('This outlet already has an opening.'));
        }

        if ($outlet->stage !== OutletStage::Pipeline) {
            throw new OpeningException(__('Only outlets in the Planned stage can start an opening.'));
        }

        if ($outlet->type->isFranchise() && $outlet->franchisee_id === null) {
            throw new OpeningException(__('Link the outlet to its franchisee company first.'));
        }

        $template = OpeningTemplate::query()
            ->where('code', OpeningTemplate::codeFor($outlet->type))
            ->where('is_active', true)
            ->with('tasks')
            ->first();

        if ($template === null || $template->tasks->isEmpty()) {
            throw new OpeningException(__('The opening template is missing. Run the OpeningTemplateSeeder.'));
        }

        return DB::transaction(function () use ($outlet, $by, $targetOpenDate, $template) {
            $opening = Opening::query()->create([
                'outlet_id' => $outlet->id,
                'opening_template_id' => $template->id,
                'status' => OpeningStatus::InProgress,
                'started_at' => today(),
                'target_open_date' => $targetOpenDate?->toDateString(),
                'started_by' => $by->id,
            ]);

            foreach ($template->tasks as $task) {
                $opening->tasks()->create([
                    'code' => $task->code,
                    'phase' => $task->phase,
                    'sort' => $task->sort,
                    'title' => $task->title,
                    'description' => $task->description,
                    'department_id' => $task->department_id,
                    'owner_type' => $task->owner_type,
                    'kind' => $task->kind,
                    'evidence' => $task->evidence,
                    'reference_label' => $task->reference_label,
                    'duration_days' => $task->duration_days,
                    'depends_on' => $task->depends_on ?? [],
                    'status' => TaskStatus::Waiting,
                ]);
            }

            $outlet->update(['stage' => OutletStage::Opening]);
            $this->refresh($opening);

            // A TR form approved before the opening started completes its task straight away.
            $approvedTr = SalesOrder::query()
                ->where('outlet_id', $outlet->id)
                ->where('status', SalesOrderStatus::Approved)
                ->latest('approved_at')
                ->first();
            $trTask = $opening->tasks()->where('code', 'tr-form')->first();
            if ($approvedTr !== null && $approvedTr->tr_no !== null && $trTask !== null && $trTask->status->isActive()) {
                $this->completeFromRecord($trTask, $by, $approvedTr->tr_no, __('Online TR form :no approved.', ['no' => $approvedTr->tr_no]));
            }

            return $opening;
        });
    }

    /**
     * Opens every waiting task whose dependencies are all finished. Its due date is counted
     * from today: the time allowed starts when the work can start.
     */
    public function refresh(Opening $opening): void
    {
        $tasks = $opening->tasks()->get()->keyBy('code');

        foreach ($tasks as $task) {
            if ($task->status !== TaskStatus::Waiting || ! $this->dependenciesFinished($task, $tasks)) {
                continue;
            }

            $task->update([
                'status' => TaskStatus::Open,
                'opened_at' => today(),
                'due_date' => today()->addDays($task->duration_days),
            ]);
        }
    }

    public function startWork(OpeningTask $task): void
    {
        $this->expectStatus($task, [TaskStatus::Open]);
        $task->update(['status' => TaskStatus::InProgress]);
    }

    public function assign(OpeningTask $task, ?User $assignee, ?Vendor $vendor): void
    {
        if ($task->status->isFinished()) {
            throw new OpeningException(__('This task is already finished.'));
        }

        $task->update(['assignee_id' => $assignee?->id, 'vendor_id' => $vendor?->id]);
    }

    /**
     * A department finishes its task.
     *
     * @param  list<UploadedFile>  $files
     */
    public function complete(OpeningTask $task, User $by, ?string $notes, ?string $reference, array $files = []): void
    {
        if ($task->kind !== TaskKind::Task || $task->owner_type !== TaskOwner::Department) {
            throw new OpeningException(__('This task is finished a different way.'));
        }

        $this->expectStatus($task, [TaskStatus::Open, TaskStatus::InProgress]);

        DB::transaction(function () use ($task, $by, $notes, $reference, $files) {
            $this->expectEvidence($task, $reference, count($files));
            $this->storeFiles($task, $files, $by);

            $task->update([
                'status' => TaskStatus::Done,
                'completed_at' => now(),
                'completed_by' => $by->id,
                'notes' => $notes,
                'reference' => $reference,
                'return_reason' => null,
            ]);

            if ($task->code === 'debtor-account' && $reference !== null) {
                $this->saveDebtorCode($task->opening->outlet, $reference);
            }

            $this->refresh($task->opening);
        });
    }

    /**
     * Completes a task from a record made elsewhere in LBMIS (an approved online TR form), so
     * no upload is needed: the record is the evidence.
     */
    public function completeFromRecord(OpeningTask $task, User $by, string $reference, string $notes): void
    {
        $this->expectStatus($task, [TaskStatus::Open, TaskStatus::InProgress, TaskStatus::Submitted]);

        DB::transaction(function () use ($task, $by, $reference, $notes) {
            $task->update([
                'status' => TaskStatus::Done,
                'completed_at' => now(),
                'completed_by' => $by->id,
                'notes' => $notes,
                'reference' => $reference,
                'return_reason' => null,
            ]);

            $this->refresh($task->opening);
        });
    }

    /**
     * A franchise owner hands in a premises document for the department to check.
     *
     * @param  list<UploadedFile>  $files
     */
    public function submit(OpeningTask $task, User $by, ?string $notes, ?string $reference, array $files = []): void
    {
        if ($task->owner_type !== TaskOwner::FranchiseOwner) {
            throw new OpeningException(__('This task is done by the department.'));
        }

        $this->expectStatus($task, [TaskStatus::Open, TaskStatus::InProgress]);

        DB::transaction(function () use ($task, $by, $notes, $reference, $files) {
            $this->expectEvidence($task, $reference, count($files));
            $this->storeFiles($task, $files, $by);

            $task->update([
                'status' => TaskStatus::Submitted,
                'submitted_at' => now(),
                'notes' => $notes,
                'reference' => $reference,
            ]);
        });
    }

    public function accept(OpeningTask $task, User $by): void
    {
        $this->expectStatus($task, [TaskStatus::Submitted]);

        DB::transaction(function () use ($task, $by) {
            $task->update([
                'status' => TaskStatus::Done,
                'completed_at' => now(),
                'completed_by' => $by->id,
                'return_reason' => null,
            ]);

            $this->refresh($task->opening);
        });
    }

    public function reject(OpeningTask $task, string $reason): void
    {
        $this->expectStatus($task, [TaskStatus::Submitted]);

        $task->update([
            'status' => TaskStatus::Open,
            'submitted_at' => null,
            'return_reason' => $reason,
        ]);
    }

    /**
     * The pre-opening audit. A fail sends the chosen tasks back to their department; the audit
     * then waits until they are finished again, and is repeated.
     *
     * @param  list<int>  $reopenTaskIds
     * @param  list<UploadedFile>  $files
     */
    public function recordAudit(
        OpeningTask $task,
        User $by,
        bool $passed,
        ?string $notes,
        array $reopenTaskIds = [],
        array $files = [],
    ): void {
        if ($task->kind !== TaskKind::Audit) {
            throw new OpeningException(__('This task is not an audit.'));
        }

        $this->expectStatus($task, [TaskStatus::Open, TaskStatus::InProgress]);

        DB::transaction(function () use ($task, $by, $passed, $notes, $reopenTaskIds, $files) {
            if ($passed) {
                $this->expectEvidence($task, null, count($files));
            } elseif ($notes === null || trim($notes) === '') {
                throw new OpeningException(__('Write down what failed.'));
            }

            $this->storeFiles($task, $files, $by);

            if ($passed) {
                $task->update([
                    'status' => TaskStatus::Done,
                    'audit_result' => 'pass',
                    'completed_at' => now(),
                    'completed_by' => $by->id,
                    'notes' => $notes,
                ]);
                $this->refresh($task->opening);

                return;
            }

            $task->update(['audit_result' => 'fail', 'notes' => $notes]);

            $toReopen = $task->opening->tasks()
                ->whereKey($reopenTaskIds)
                ->where('kind', TaskKind::Task)
                ->get();

            foreach ($toReopen as $failed) {
                $this->reopen($failed, __('Failed pre-opening audit: :notes', ['notes' => $notes]));
            }
        });
    }

    /**
     * Management approval. Approving go-live moves the outlet to Open.
     */
    public function approve(OpeningTask $task, User $by, ?string $notes = null): void
    {
        if ($task->kind !== TaskKind::Approval) {
            throw new OpeningException(__('This task is not an approval.'));
        }

        $this->expectStatus($task, [TaskStatus::Open, TaskStatus::InProgress]);

        DB::transaction(function () use ($task, $by, $notes) {
            $task->update([
                'status' => TaskStatus::Done,
                'completed_at' => now(),
                'completed_by' => $by->id,
                'notes' => $notes,
            ]);

            if ($task->code === 'go-live') {
                $this->goLive($task->opening, $by);
            }

            $this->refresh($task->opening);
        });
    }

    /**
     * Not every outlet needs every task (no helmet machine, say). Audits and approvals can't be skipped.
     */
    public function skip(OpeningTask $task, User $by, string $reason): void
    {
        if ($task->kind !== TaskKind::Task) {
            throw new OpeningException(__('Audits and approvals can\'t be marked not needed.'));
        }

        if ($task->status->isFinished()) {
            throw new OpeningException(__('This task is already finished.'));
        }

        DB::transaction(function () use ($task, $by, $reason) {
            $task->update([
                'status' => TaskStatus::Skipped,
                'completed_at' => now(),
                'completed_by' => $by->id,
                'notes' => $reason,
            ]);

            $this->refresh($task->opening);
        });
    }

    /**
     * Sends a finished task back to its department. Unfinished tasks that depend on it wait
     * again, and so do audits and approvals that already passed, since they must be done again.
     */
    public function reopen(OpeningTask $task, string $reason): void
    {
        $task->update([
            'status' => TaskStatus::Open,
            'opened_at' => today(),
            'due_date' => today()->addDays($task->duration_days),
            'completed_at' => null,
            'completed_by' => null,
            'submitted_at' => null,
            'return_reason' => $reason,
        ]);

        $tasks = $task->opening->tasks()->get();
        $this->sendDependentsBackToWaiting($task->code, $tasks, []);
    }

    /**
     * @param  Collection<int, OpeningTask>  $tasks
     * @param  list<string>  $seen
     */
    private function sendDependentsBackToWaiting(string $code, Collection $tasks, array $seen): void
    {
        foreach ($tasks as $dependent) {
            if (! in_array($code, $dependent->dependencyCodes(), true) || in_array($dependent->code, $seen, true)) {
                continue;
            }

            $seen[] = $dependent->code;
            $mustRedo = $dependent->kind !== TaskKind::Task;

            if ($dependent->status->isActive() || ($mustRedo && $dependent->status === TaskStatus::Done)) {
                $dependent->update([
                    'status' => TaskStatus::Waiting,
                    'opened_at' => null,
                    'due_date' => null,
                    'completed_at' => null,
                    'completed_by' => null,
                    'audit_result' => $dependent->kind === TaskKind::Audit ? $dependent->audit_result : null,
                ]);
            }

            $this->sendDependentsBackToWaiting($dependent->code, $tasks, $seen);
        }
    }

    /**
     * Each outlet has its own AutoCount debtor account (a franchisee with three outlets has three).
     */
    private function saveDebtorCode(Outlet $outlet, string $code): void
    {
        $code = strtoupper(trim($code));

        $takenBy = Outlet::query()->where('debtor_code', $code)->whereKeyNot($outlet->id)->value('code');
        if ($takenBy !== null) {
            throw new OpeningException(__('Debtor code :code is already used by outlet :outlet.', ['code' => $code, 'outlet' => $takenBy]));
        }

        $outlet->update(['debtor_code' => $code]);
    }

    private function goLive(Opening $opening, User $by): void
    {
        $opening->update([
            'status' => OpeningStatus::Live,
            'went_live_at' => now(),
            'approved_by' => $by->id,
        ]);

        $opening->outlet->update([
            'stage' => OutletStage::Operating,
            'opened_at' => $opening->outlet->opened_at ?? today(),
        ]);
    }

    /**
     * @param  Collection<array-key, OpeningTask>  $tasks
     */
    private function dependenciesFinished(OpeningTask $task, Collection $tasks): bool
    {
        foreach ($task->dependencyCodes() as $code) {
            $dependency = $tasks->get($code);

            if ($dependency !== null && ! $dependency->status->isFinished()) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<TaskStatus>  $allowed
     */
    private function expectStatus(OpeningTask $task, array $allowed): void
    {
        if (! in_array($task->status, $allowed, true)) {
            throw new OpeningException(__('This task is :status, so that can\'t be done now.', [
                'status' => strtolower($task->status->label()),
            ]));
        }
    }

    private function expectEvidence(OpeningTask $task, ?string $reference, int $newFiles): void
    {
        if ($task->evidence->isRequired() && $newFiles === 0 && ! $task->files()->exists()) {
            throw new OpeningException(__('Upload a :evidence first.', ['evidence' => strtolower($task->evidence->label())]));
        }

        if ($task->reference_label !== null && ($reference === null || trim($reference) === '')) {
            throw new OpeningException(__('Fill in the :label.', ['label' => $task->reference_label]));
        }
    }

    /**
     * @param  list<UploadedFile>  $files
     */
    private function storeFiles(OpeningTask $task, array $files, User $by): void
    {
        $disk = (string) config('lbmis.documents_disk', 'documents');

        foreach ($files as $file) {
            $path = Storage::disk($disk)->putFile("openings/{$task->opening_id}/{$task->id}", $file);

            if ($path === false) {
                throw new OpeningException(__('The file could not be saved. Try again.'));
            }

            $task->files()->create([
                'disk' => $disk,
                'path' => $path,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'mime' => $file->getMimeType(),
                'size' => (int) $file->getSize(),
                'uploaded_by' => $by->id,
            ]);
        }
    }
}
