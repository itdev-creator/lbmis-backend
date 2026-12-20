<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - Customers: the people (franchise owners, directors, partners). They sign in; franchisees don't.
 * - Franchisees become business entities: company, business or cooperative, with a type and SSM/SKM ID.
 * - A customer can belong to many franchisees, and a franchisee can have many customers.
 * - Documents (IC, SSM, receipts) for customers and franchisees.
 * - TR form: a price list with machine models, logos for the letterhead, customer and file kinds.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete(); // their login
            $table->string('name');
            $table->string('id_type', 20)->default('mykad');   // mykad | passport
            $table->string('id_number', 30)->nullable()->unique();
            $table->string('email')->nullable()->unique();
            $table->string('phone', 30)->nullable();
            $table->text('address')->nullable();
            $table->string('status', 20)->default('pending')->index(); // pending | verified
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('customer_franchisee', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('franchisee_id')->constrained()->cascadeOnDelete();
            $table->string('position', 30)->default('owner'); // owner | director | partner | shareholder | other
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
            $table->unique(['customer_id', 'franchisee_id']);
        });

        Schema::table('franchisees', function (Blueprint $table) {
            $table->string('entity_type', 20)->default('company')->after('company_name');   // company | business | cooperative
            $table->string('entity_subtype', 30)->nullable()->after('entity_type');          // sdn_bhd, llp, koperasi, ...
            $table->string('status', 20)->default('verified')->after('is_active')->index();  // pending | verified
            $table->foreignId('verified_by')->nullable()->after('status')->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable()->after('verified_by');
        });

        // Files about a customer or franchisee: IC front and back, SSM documents, licences.
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->morphs('documentable');
            $table->string('kind', 30)->index();
            $table->string('disk', 30);
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Existing franchise owner logins become customers of their franchisee.
        $ownerRoleId = DB::table('roles')->where('name', 'franchise-owner')->value('id');
        if ($ownerRoleId !== null) {
            $owners = DB::table('users')
                ->join('model_has_roles', fn ($join) => $join->on('model_has_roles.model_id', '=', 'users.id')
                    ->where('model_has_roles.model_type', 'App\\Models\\User'))
                ->where('model_has_roles.role_id', $ownerRoleId)
                ->get(['users.id', 'users.name', 'users.email', 'users.phone', 'users.franchisee_id']);

            foreach ($owners as $owner) {
                $customerId = DB::table('customers')->insertGetId([
                    'user_id' => $owner->id,
                    'name' => $owner->name,
                    'email' => $owner->email,
                    'phone' => $owner->phone,
                    'status' => 'verified',
                    'verified_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                if ($owner->franchisee_id !== null) {
                    DB::table('customer_franchisee')->insert([
                        'customer_id' => $customerId,
                        'franchisee_id' => $owner->franchisee_id,
                        'position' => 'owner',
                        'is_primary' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            DB::table('roles')->where('id', $ownerRoleId)->update(['label' => 'Customer (franchise owner)']);
        }

        // TR form: the price list. Items are the rows of the form; some have models with their own price.
        Schema::create('price_items', function (Blueprint $table) {
            $table->id();
            $table->string('description');
            $table->decimal('unit_price', 12, 2)->default(0); // used when the item has no models
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('price_item_models', function (Blueprint $table) {
            $table->id();
            $table->foreignId('price_item_id')->constrained()->cascadeOnDelete();
            $table->string('model', 50);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['price_item_id', 'model']);
        });

        Schema::table('sales_companies', function (Blueprint $table) {
            $table->string('logo_path')->nullable()->after('website');
        });

        Schema::table('sales_orders', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('franchisee_id')->constrained()->nullOnDelete();
        });

        Schema::table('sales_order_items', function (Blueprint $table) {
            $table->string('model', 50)->nullable()->after('description');
        });

        // What each attached file is: signed copy, payment receipt or quotation.
        Schema::table('sales_order_files', function (Blueprint $table) {
            $table->string('kind', 30)->default('signed_copy')->after('sales_order_id');
        });
    }

    public function down(): void
    {
        Schema::table('sales_order_files', fn (Blueprint $table) => $table->dropColumn('kind'));
        Schema::table('sales_order_items', fn (Blueprint $table) => $table->dropColumn('model'));
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
        });
        Schema::table('sales_companies', fn (Blueprint $table) => $table->dropColumn('logo_path'));
        Schema::dropIfExists('price_item_models');
        Schema::dropIfExists('price_items');
        Schema::dropIfExists('documents');
        Schema::table('franchisees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('verified_by');
            $table->dropColumn(['entity_type', 'entity_subtype', 'status', 'verified_at']);
        });
        Schema::dropIfExists('customer_franchisee');
        Schema::dropIfExists('customers');
    }
};
