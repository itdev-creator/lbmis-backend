<?php

namespace Database\Seeders;

use App\Enums\TaskEvidence;
use App\Enums\TaskKind;
use App\Enums\TaskOwner;
use App\Models\Department;
use App\Models\OpeningTemplate;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The default opening checklists from the URS: W1 (corporate: Own, JV) and W2 (franchise, Alacart).
 *
 * Every deploy runs this. It only fills a template that has no tasks yet, so changes made to a
 * template later are never overwritten. Safe on staging/production:
 *   php artisan db:seed --class=OpeningTemplateSeeder --force
 *
 * Each task: [code, phase, department code or 'OWNER', title, evidence, days allowed, depends on, options]
 *   phase       1 Approve and start, 2 Premises and licences, 3 Build, 4 Fit-out, 5 Audit and go-live
 *   OWNER       done by the franchise owner in the portal, accepted or rejected by Admin / HR
 *   days        time allowed once the task opens (all the tasks it depends on are finished)
 *   options     kind (audit | approval), ref (a reference number asked for on completion), note
 */
class OpeningTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(DepartmentSeeder::class);

        DB::transaction(function () {
            $this->seed(OpeningTemplate::CORPORATE, 'Corporate outlet opening (Own, JV)', $this->corporate());
            $this->seed(OpeningTemplate::FRANCHISE, 'Franchise outlet opening (Franchise, Alacart)', $this->franchise());
        });
    }

    /**
     * @param  list<array{0: string, 1: int, 2: string, 3: string, 4: string, 5: int, 6: list<string>|string, 7?: array<string, string>}>  $tasks
     */
    private function seed(string $code, string $name, array $tasks): void
    {
        $template = OpeningTemplate::query()->firstOrCreate(['code' => $code], ['name' => $name]);

        if ($template->tasks()->exists()) {
            return;
        }

        $departments = Department::query()->pluck('id', 'code');
        $codes = array_column($tasks, 0);

        foreach ($tasks as $sort => $task) {
            [$taskCode, $phase, $owner, $title, $evidence, $days, $dependsOn] = $task;
            $options = $task[7] ?? [];

            // 'before-audit' = every task in phases 1-4 that is not an approval.
            if (is_string($dependsOn)) {
                $dependsOn = array_values(array_map(
                    fn (array $t) => $t[0],
                    array_filter($tasks, fn (array $t) => $t[1] < 5 && ($t[7]['kind'] ?? 'task') !== 'approval'),
                ));
            }

            foreach ($dependsOn as $dependency) {
                if (! in_array($dependency, $codes, true)) {
                    throw new \LogicException("Opening template {$code}: {$taskCode} depends on unknown task {$dependency}.");
                }
            }

            $isOwner = $owner === 'OWNER';

            $template->tasks()->create([
                'code' => $taskCode,
                'phase' => $phase,
                'sort' => ($sort + 1) * 10,
                'title' => $title,
                'description' => $options['note'] ?? null,
                // Owner tasks are reviewed by Admin / HR.
                'department_id' => $departments[$isOwner ? 'ADMIN' : $owner] ?? null,
                'owner_type' => $isOwner ? TaskOwner::FranchiseOwner : TaskOwner::Department,
                'kind' => TaskKind::from($options['kind'] ?? 'task'),
                'evidence' => TaskEvidence::from($evidence),
                'reference_label' => $options['ref'] ?? null,
                'duration_days' => $days,
                'depends_on' => $dependsOn,
            ]);
        }
    }

    /**
     * URS W1: new corporate outlet opening (Own and JV).
     *
     * @return list<array{0: string, 1: int, 2: string, 3: string, 4: string, 5: int, 6: list<string>|string, 7?: array<string, string>}>
     */
    private function corporate(): array
    {
        $keys = ['keys-handover'];

        return [
            ['site-approval', 1, 'MGMT', 'Approve the site', 'none', 3, [], ['kind' => 'approval']],

            ['tenancy', 2, 'ADMIN', 'Sign the tenancy agreement', 'document', 14, ['site-approval']],
            ['utilities', 2, 'ADMIN', 'Register water and electricity', 'document', 14, ['site-approval']],
            ['permit', 2, 'ADMIN', 'Get the business permit and licence', 'document', 30, ['site-approval']],
            ['bomba', 2, 'ADMIN', 'Get the Bomba certificate', 'document', 30, ['site-approval']],
            ['st-gas', 2, 'ADMIN', 'Get the ST gas licence', 'document', 30, ['site-approval']],
            ['insurance', 2, 'ADMIN', 'Arrange insurance', 'document', 14, ['site-approval']],
            ['keys-handover', 2, 'ADMIN', 'Start the rental, collect the keys and hand them to Project', 'photo', 7, ['tenancy'],
                ['note' => 'Renovation can start once Project has the keys.']],
            ['debtor-account', 2, 'FIN', 'Import the outlet into AutoCount and create its debtor account', 'none', 5, ['site-approval'],
                ['ref' => 'AutoCount debtor code', 'note' => 'The debtor account is the outlet\'s ID and reference in AutoCount.']],
            ['autocount-setup', 2, 'FIN', 'Set up inventory, purchasing and orders in AutoCount', 'none', 7, ['debtor-account']],

            ['renovation', 3, 'PROJ', 'Renovation', 'photo', 30, $keys],
            ['wiring', 3, 'PROJ', 'Wiring and piping', 'photo', 14, $keys],
            ['cctv-install', 3, 'PROJ', 'CCTV wiring and installation (decoder and camera)', 'photo', 14, $keys],
            ['gas-system', 3, 'PROJ', 'Gas system', 'photo', 14, $keys],
            ['machine-install', 3, 'PROJ', 'Install machines and token changer; record each machine\'s serial number', 'photo', 7,
                ['renovation', 'wiring', 'gas-system']],
            ['vending-install', 3, 'PROJ', 'Install vending, massage chair and helmet machines', 'photo', 7, ['renovation']],

            ['machine-setting', 4, 'TECH', 'Set up the machines and token changer', 'none', 3, ['machine-install']],
            ['commissioning', 4, 'TECH', 'Test and commission the machines', 'photo', 3, ['machine-setting']],
            ['internet', 4, 'IT', 'Install Maxis internet', 'none', 7, ['renovation'], ['ref' => 'Internet account no.']],
            ['lbpaylinker', 4, 'IT', 'Install LBPayLinker cashless', 'photo', 3, ['machine-setting']],
            ['cctv-online', 4, 'IT', 'Configure CCTV online access', 'none', 3, ['cctv-install', 'internet']],
            ['google-maps', 4, 'IT', 'Create the Google Maps location', 'none', 3, ['renovation'], ['ref' => 'Google Maps link']],
            ['vending-setup', 4, 'VEND', 'Set up and test vending, massage chair and helmet machines; load stock', 'photo', 3, ['vending-install']],
            ['signboard', 4, 'BRAND', 'Install the signboard and wallpaper', 'photo', 7, ['renovation']],
            ['opening-soon', 4, 'BRAND', 'Send the opening-soon postal blast', 'none', 3, ['signboard']],
            ['cleaner', 4, 'OPS', 'Hire and train the cleaner or laundry attendant (LA)', 'none', 14, ['site-approval']],

            ['pre-opening-audit', 5, 'AUDIT', 'Pre-opening compliance audit: outlet condition, machines, cashless, branding', 'photo', 3,
                'before-audit', ['kind' => 'audit']],
            ['go-live', 5, 'MGMT', 'Approve go-live', 'none', 2, ['pre-opening-audit'], ['kind' => 'approval']],
            ['grand-opening', 5, 'BRAND', 'Send the grand-opening postal blast', 'none', 3, ['go-live']],
        ];
    }

    /**
     * URS W2: new franchise or Alacart outlet opening.
     *
     * @return list<array{0: string, 1: int, 2: string, 3: string, 4: string, 5: int, 6: list<string>|string, 7?: array<string, string>}>
     */
    private function franchise(): array
    {
        $build = ['owner-tenancy', 'deposit'];

        return [
            ['tr-form', 1, 'SALES', 'Record the TR form (sales order) and the booking', 'document', 3, [], ['ref' => 'TR form no.']],
            ['debtor-account', 1, 'FIN', 'Create the debtor code and set up AutoCount', 'none', 5, ['tr-form'], ['ref' => 'AutoCount debtor code']],
            ['deposit', 1, 'SALES', 'Send the quotation and receive the 30% deposit', 'document', 7, ['tr-form'],
                ['ref' => 'Receipt no.', 'note' => 'Upload the buyer\'s receipt. Finance records it and issues the invoice.']],
            ['franchise-agreement', 1, 'ADMIN', 'Prepare, sign and stamp the franchise agreement', 'document', 14, ['tr-form'],
                ['ref' => 'Agreement no.']],
            ['onboarding', 1, 'FRAN', 'Onboard the owner and create their LBMIS login', 'none', 7, ['franchise-agreement']],

            ['owner-tenancy', 2, 'OWNER', 'Tenancy agreement', 'document', 14, ['onboarding']],
            ['owner-utilities', 2, 'OWNER', 'Water and electricity registration', 'document', 14, ['onboarding']],
            ['owner-permit', 2, 'OWNER', 'Business permit and licence', 'document', 30, ['onboarding']],
            ['owner-bomba', 2, 'OWNER', 'Bomba certificate', 'document', 30, ['onboarding']],
            ['owner-st-gas', 2, 'OWNER', 'ST gas licence', 'document', 30, ['onboarding']],
            ['owner-insurance', 2, 'OWNER', 'Insurance', 'document', 14, ['onboarding']],
            ['owner-internet', 2, 'OWNER', 'Internet installed', 'none', 14, ['owner-tenancy'], ['ref' => 'Internet account no.']],
            ['owner-cleaner', 2, 'OWNER', 'Cleaner hired', 'none', 30, ['onboarding']],

            ['second-payment', 3, 'SALES', 'Receive the 30% payment when renovation starts', 'document', 7, ['deposit'], ['ref' => 'Receipt no.']],
            ['renovation', 3, 'PROJ', 'Renovation', 'photo', 30, $build],
            ['wiring', 3, 'PROJ', 'Wiring and piping', 'photo', 14, $build],
            ['cctv-install', 3, 'PROJ', 'CCTV wiring and installation (decoder and camera)', 'photo', 14, $build],
            ['gas-system', 3, 'PROJ', 'Gas system', 'photo', 14, $build],
            ['final-payment', 3, 'SALES', 'Receive the 40% payment before machines are sent and installed', 'document', 14, ['second-payment'],
                ['ref' => 'Receipt no.']],
            ['machine-install', 3, 'PROJ', 'Install machines and token changer; record each machine\'s serial number', 'photo', 7,
                ['renovation', 'wiring', 'gas-system', 'final-payment']],
            ['vending-install', 3, 'PROJ', 'Install the vending machine', 'photo', 7, ['renovation']],

            ['machine-setting', 4, 'TECH', 'Set up the machines and token changer', 'none', 3, ['machine-install']],
            ['commissioning', 4, 'TECH', 'Test and commission the machines', 'photo', 3, ['machine-setting']],
            ['iot-agreement', 4, 'SALES', 'LBPayLinker IoT agreement: reserve devices with IT, Admin / HR prepares it, owner signs', 'document', 7,
                ['machine-install'], ['ref' => 'IoT agreement no.', 'note' => 'The agreement lists the recorded machine serial numbers.']],
            ['lbpaylinker', 4, 'IT', 'Install LBPayLinker cashless (within 7 days of the signed IoT agreement)', 'photo', 7,
                ['iot-agreement', 'machine-setting']],
            ['cctv-online', 4, 'IT', 'Configure CCTV online access', 'none', 3, ['cctv-install', 'owner-internet']],
            ['google-maps', 4, 'IT', 'Create the Google Maps location', 'none', 3, ['renovation'], ['ref' => 'Google Maps link']],
            ['vending-setup', 4, 'VEND', 'Set up and test the vending machine; load stock', 'photo', 3, ['vending-install']],
            ['signboard', 4, 'BRAND', 'Install the signboard and wallpaper', 'photo', 7, ['renovation']],
            ['opening-soon', 4, 'BRAND', 'Send the opening-soon postal blast', 'none', 3, ['signboard']],
            ['rangers-plan', 4, 'SALES', 'Plan opening-day rangers and materials with the owner and Branding', 'none', 7, ['signboard']],

            ['pre-opening-audit', 5, 'AUDIT', 'Pre-opening compliance audit: outlet condition, machines, cashless, branding', 'photo', 3,
                'before-audit', ['kind' => 'audit']],
            ['go-live', 5, 'MGMT', 'Approve go-live', 'none', 2, ['pre-opening-audit'], ['kind' => 'approval']],
            ['opening-day', 5, 'BRAND', 'Rangers on opening day (Branding and Sales)', 'photo', 1, ['go-live']],
        ];
    }
}
