<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 3: outlet openings (URS W1 and W2), machines and vendors.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Internal teams or outside contractors that Project can give a job to.
        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('trade', 100)->nullable();       // e.g. Renovation, Wiring, CCTV
            $table->boolean('is_internal')->default(false);  // an in-house team rather than a contractor
            $table->string('contact_name')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Every machine at an outlet (URS-OR-03). Also the basis for the branding fee (W8).
        Schema::create('machines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outlet_id')->constrained()->cascadeOnDelete();
            $table->string('category', 30)->index();        // App\Enums\MachineCategory
            $table->string('model')->nullable();            // e.g. Washer 14KG (drum 9:1) Euro std
            $table->string('brand', 100)->nullable();
            $table->unsignedSmallInteger('capacity_kg')->nullable();
            $table->string('serial_no', 100)->nullable()->unique();
            $table->boolean('is_stacked')->default(false);  // a stacked unit counts as 2 for the branding fee
            $table->date('installed_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // Opening checklists: one for corporate outlets (W1), one for franchise outlets (W2).
        Schema::create('opening_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();           // corporate | franchise
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('opening_template_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opening_template_id')->constrained()->cascadeOnDelete();
            $table->string('code', 40);
            $table->unsignedTinyInteger('phase');            // config('lbmis.opening_phases')
            $table->unsignedSmallInteger('sort')->default(0);
            $table->string('title');
            $table->text('description')->nullable();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->string('owner_type', 20)->default('department'); // App\Enums\TaskOwner
            $table->string('kind', 20)->default('task');            // App\Enums\TaskKind
            $table->string('evidence', 20)->default('none');        // App\Enums\TaskEvidence
            $table->string('reference_label', 60)->nullable();      // e.g. "TR form no." asked for on completion
            $table->unsignedSmallInteger('duration_days')->default(7); // time allowed once the task opens
            $table->json('depends_on')->nullable();                 // codes of tasks that must finish first
            $table->timestamps();
            $table->unique(['opening_template_id', 'code']);
        });

        Schema::create('openings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outlet_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('opening_template_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('in_progress')->index(); // App\Enums\OpeningStatus
            $table->date('started_at');
            $table->date('target_open_date')->nullable();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('went_live_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // A copy of the template's tasks for one opening, so later template edits don't change it.
        Schema::create('opening_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opening_id')->constrained()->cascadeOnDelete();
            $table->string('code', 40);
            $table->unsignedTinyInteger('phase');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->string('title');
            $table->text('description')->nullable();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->string('owner_type', 20)->default('department');
            $table->string('kind', 20)->default('task');
            $table->string('evidence', 20)->default('none');
            $table->string('reference_label', 60)->nullable();
            $table->unsignedSmallInteger('duration_days')->default(7);
            $table->json('depends_on')->nullable();
            $table->string('status', 20)->default('waiting')->index(); // App\Enums\TaskStatus
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->date('opened_at')->nullable();
            $table->date('due_date')->nullable()->index();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reference', 100)->nullable();
            $table->string('audit_result', 10)->nullable();   // pass | fail
            $table->text('notes')->nullable();
            $table->text('return_reason')->nullable();         // why it was rejected or reopened
            $table->timestamps();
            $table->unique(['opening_id', 'code']);
        });

        Schema::create('opening_task_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opening_task_id')->constrained()->cascadeOnDelete();
            $table->string('disk', 30);
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opening_task_files');
        Schema::dropIfExists('opening_tasks');
        Schema::dropIfExists('openings');
        Schema::dropIfExists('opening_template_tasks');
        Schema::dropIfExists('opening_templates');
        Schema::dropIfExists('machines');
        Schema::dropIfExists('vendors');
    }
};
