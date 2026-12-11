<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - Roles are kept in the database so the system admin can create and change them.
 * - Franchise owners can sign in with their company's SSM number.
 * - The AutoCount debtor code belongs to each outlet, not to the franchisee company.
 */
return new class extends Migration
{
    public function up(): void
    {
        $roles = config('permission.table_names.roles', 'roles');

        Schema::table($roles, function (Blueprint $table) {
            $table->string('label')->nullable()->after('name');
            $table->string('description', 500)->nullable()->after('label');
            $table->string('outlet_scope', 20)->default('none')->after('description'); // all | assigned | owned | none
            $table->boolean('is_system')->default(false)->after('outlet_scope');       // built-in: can't be renamed or deleted
        });

        // The built-in roles keep the label and outlet scope they had in config/lbmis.php.
        foreach ((array) config('lbmis.roles', []) as $name => $definition) {
            DB::table($roles)->where('name', $name)->update([
                'label' => $definition['label'] ?? $name,
                'outlet_scope' => $definition['outlet_scope'] ?? 'none',
                'is_system' => true,
            ]);
        }

        Schema::table('users', function (Blueprint $table) {
            // Second login ID besides the email: the SSM number for franchise owners.
            $table->string('username', 50)->nullable()->unique()->after('email');
        });

        Schema::table('outlets', function (Blueprint $table) {
            $table->string('debtor_code', 30)->nullable()->unique()->after('code');
        });

        // A franchisee with a single outlet keeps its debtor code on that outlet.
        $withCode = DB::table('franchisees')->whereNotNull('autocount_debtor_code')->get(['id', 'autocount_debtor_code']);
        foreach ($withCode as $franchisee) {
            $outletIds = DB::table('outlets')->where('franchisee_id', $franchisee->id)->pluck('id');
            if ($outletIds->count() === 1) {
                DB::table('outlets')->where('id', $outletIds->first())->update(['debtor_code' => $franchisee->autocount_debtor_code]);
            }
        }

        Schema::table('franchisees', function (Blueprint $table) {
            $table->dropUnique(['autocount_debtor_code']);
            $table->dropColumn('autocount_debtor_code');
        });
    }

    public function down(): void
    {
        Schema::table('franchisees', function (Blueprint $table) {
            $table->string('autocount_debtor_code', 30)->nullable()->unique();
        });

        Schema::table('outlets', function (Blueprint $table) {
            $table->dropUnique(['debtor_code']);
            $table->dropColumn('debtor_code');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
        });

        Schema::table(config('permission.table_names.roles', 'roles'), function (Blueprint $table) {
            $table->dropColumn(['label', 'description', 'outlet_scope', 'is_system']);
        });
    }
};
