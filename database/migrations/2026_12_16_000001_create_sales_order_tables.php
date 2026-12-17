<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The online TR form (Sales Confirmation Order), URS W2 step 1.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The company that sells under each brand: LaundryBar is sold by City Coin Laundry Sdn Bhd, and so on.
        Schema::create('sales_companies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();             // laundrybar | laundrylab | zumo | alacart
            $table->string('booking_label', 60);              // what the buyer books: "LaundryBar"
            $table->string('name');                           // City Coin Laundry Sdn Bhd
            $table->string('registration_no', 50)->nullable();
            $table->text('address')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('website')->nullable();
            $table->string('bank_payee')->nullable();         // "All payment to be made payable to ..."
            $table->text('bank_accounts')->nullable();        // one account per line
            $table->string('tr_prefix', 10);                  // LB -> TR no. LB002512
            $table->unsignedInteger('next_tr_number')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('sales_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_company_id')->constrained()->restrictOnDelete();
            $table->string('tr_no', 30)->nullable()->unique(); // given when the form is submitted
            $table->string('status', 20)->default('draft')->index(); // App\Enums\SalesOrderStatus
            $table->date('order_date');

            // Payment received with the booking
            $table->string('received_from')->nullable();
            $table->string('payment_method', 20)->nullable();  // cheque | transfer | card | other
            $table->string('payment_reference')->nullable();   // cheque no., transfer ref.
            $table->decimal('amount_received', 12, 2)->default(0);
            $table->string('quotation_ref', 60)->nullable();

            // Totals, worked out from the items
            $table->decimal('gross_total', 12, 2)->default(0);
            $table->decimal('sst_rate', 5, 2)->default(0);     // percent
            $table->decimal('sst_amount', 12, 2)->default(0);
            $table->decimal('grand_total', 12, 2)->default(0);

            // Customer's details
            $table->string('customer_name');
            $table->string('ic_number', 30)->nullable();
            $table->string('contact_no', 30)->nullable();
            $table->string('email')->nullable();
            $table->text('outlet_address')->nullable();

            $table->foreignId('franchisee_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('outlet_id')->nullable()->constrained()->nullOnDelete();

            // Order taken by / approved by / confirmed by
            $table->foreignId('sales_person_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('confirmed_by_name')->nullable();
            $table->date('confirmed_at')->nullable();
            $table->text('return_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('sales_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_order_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->string('description');
            $table->string('details')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->timestamps();
        });

        // Signed copy, payment receipts.
        Schema::create('sales_order_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_order_id')->constrained()->cascadeOnDelete();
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
        Schema::dropIfExists('sales_order_files');
        Schema::dropIfExists('sales_order_items');
        Schema::dropIfExists('sales_orders');
        Schema::dropIfExists('sales_companies');
    }
};
