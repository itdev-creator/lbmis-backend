<?php

namespace Tests\Feature\Sales;

use App\Enums\OutletStage;
use App\Enums\SalesOrderStatus;
use App\Enums\TaskStatus;
use App\Models\Customer;
use App\Models\Franchisee;
use App\Models\Outlet;
use App\Models\PriceItem;
use App\Models\SalesCompany;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\Openings\OpeningWorkflow;
use App\Services\Sales\SalesOrderException;
use App\Services\Sales\SalesOrders;
use Database\Seeders\OpeningTemplateSeeder;
use Database\Seeders\PriceListSeeder;
use Database\Seeders\SalesCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SalesOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $sales;

    private User $manager;

    private SalesCompany $laundryBar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('lbmis:sync-permissions')->assertSuccessful();
        $this->seed([OpeningTemplateSeeder::class, SalesCompanySeeder::class, PriceListSeeder::class]);
        Storage::fake('documents');

        $this->sales = User::factory()->role('admin-staff')->create();
        $this->manager = User::factory()->role('manager')->create();
        $this->laundryBar = SalesCompany::query()->where('code', 'laundrybar')->firstOrFail();
    }

    private function draft(array $items = [['description' => 'Washer-14KG (drum 9:1) Euro std', 'quantity' => 2, 'unit_price' => '12500.50']]): SalesOrder
    {
        return app(SalesOrders::class)->saveDraft(null, [
            'sales_company_id' => $this->laundryBar->id,
            'order_date' => now()->toDateString(),
            'customer_name' => 'Tan Ah Kow',
            'sst_rate' => '8',
        ], $items, $this->sales);
    }

    public function test_sales_fills_in_the_tr_form_online_and_totals_are_worked_out(): void
    {
        Livewire::actingAs($this->sales)->test('pages::sales-orders.form')
            ->assertSet('sales_company_id', (string) $this->laundryBar->id)
            ->set('customer_name', 'Tan Ah Kow')
            ->set('ic_number', '800101-14-5555')
            ->set('received_from', 'Tan Ah Kow')
            ->set('payment_method', 'transfer')
            ->set('amount_received', '30000')
            ->set('items.0.quantity', '3')          // Washer-14KG
            ->set('items.0.unit_price', '12000')
            ->set('items.4.quantity', '2')          // Stack Dryer - 15KG
            ->set('items.4.unit_price', '9999.99')
            ->set('items.4.details', 'Grey')
            ->set('sst_rate', '8')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $order = SalesOrder::query()->with('items')->sole();

        $this->assertSame(SalesOrderStatus::Draft, $order->status);
        $this->assertNull($order->tr_no);
        $this->assertCount(2, $order->items);
        $this->assertSame('Grey', $order->items->firstWhere('description', 'Stack Dryer - 15KG')?->details);
        // 36,000.00 + 19,999.98 = 55,999.98; SST 8% = 4,480.00 (rounded to the sen)
        $this->assertSame('55999.98', $order->gross_total);
        $this->assertSame('4480.00', $order->sst_amount);
        $this->assertSame('60479.98', $order->grand_total);
        $this->assertSame('30000.00', $order->amount_received);
        $this->assertSame($this->sales->id, $order->sales_person_id);
    }

    public function test_picking_a_model_fills_in_its_price_from_the_price_list(): void
    {
        $washer = PriceItem::query()->where('description', 'Washer-14KG (drum 9:1) Euro std')->firstOrFail();
        $washer->models()->where('model', 'IA135')->update(['unit_price' => '15800.00']);

        Livewire::actingAs($this->sales)->test('pages::sales-orders.form')
            ->assertSet('items.0.description', 'Washer-14KG (drum 9:1) Euro std')
            ->set('items.0.model', 'IA135')
            ->assertSet('items.0.unit_price', '15800.00')
            ->set('items.0.quantity', '2')
            ->set('customer_name', 'Tan Ah Kow')
            ->call('save')
            ->assertHasNoErrors();

        $item = SalesOrder::query()->sole()->items()->sole();
        $this->assertSame('IA135', $item->model);
        $this->assertSame('31600.00', $item->total);
    }

    public function test_customer_is_picked_from_the_database_and_fills_in_the_form(): void
    {
        $franchisee = Franchisee::factory()->create();
        $customer = Customer::factory()->create(['name' => 'Lim Mei Ling', 'id_number' => '850505-10-1234', 'phone' => '012-3456789']);
        $customer->franchisees()->attach($franchisee->id, ['position' => 'owner', 'is_primary' => true]);

        Livewire::actingAs($this->sales)->test('pages::sales-orders.form')
            ->set('customerSearch', 'Lim Mei')
            ->assertSee('Lim Mei Ling')
            ->call('pickCustomer', $customer->id)
            ->assertSet('received_from', 'Lim Mei Ling')
            ->assertSet('customer_name', 'Lim Mei Ling')
            ->assertSet('ic_number', '850505-10-1234')
            ->assertSet('contact_no', '012-3456789')
            ->assertSet('franchisee_id', (string) $franchisee->id)
            ->set('items.10.quantity', '1')
            ->set('items.10.unit_price', '500')
            ->set('receipts', [UploadedFile::fake()->image('receipt.jpg')])
            ->set('quotations', [UploadedFile::fake()->create('quote.pdf', 50, 'application/pdf')])
            ->call('save')
            ->assertHasNoErrors();

        $order = SalesOrder::query()->with('files')->sole();
        $this->assertSame($customer->id, $order->customer_id);
        $this->assertEqualsCanonicalizing(['receipt', 'quotation'], $order->files->pluck('kind')->all());
    }

    public function test_submitting_gives_each_company_its_own_running_tr_number(): void
    {
        $this->laundryBar->update(['next_tr_number' => 2512]);
        $orders = app(SalesOrders::class);

        $first = $this->draft();
        $second = $this->draft();
        $orders->submit($first, $this->sales);
        $orders->submit($second, $this->sales);

        $this->assertSame('LB002512', $first->fresh()?->tr_no);
        $this->assertSame('LB002513', $second->fresh()?->tr_no);
        $this->assertSame(2514, $this->laundryBar->fresh()?->next_tr_number);
        $this->assertSame(SalesOrderStatus::Submitted, $first->fresh()?->status);
    }

    public function test_an_empty_form_cannot_be_submitted(): void
    {
        $this->expectException(SalesOrderException::class);
        app(SalesOrders::class)->submit($this->draft([]), $this->sales);
    }

    public function test_sales_manager_approves_or_sends_back_and_the_number_is_kept(): void
    {
        $order = $this->draft();
        app(SalesOrders::class)->submit($order, $this->sales);
        $trNo = $order->fresh()?->tr_no;

        Livewire::actingAs($this->manager)->test('pages::sales-orders.show', ['salesOrder' => $order])
            ->call('openSendBack')
            ->set('reason', 'Wrong unit price')
            ->call('sendBack')
            ->assertHasNoErrors();

        $order->refresh();
        $this->assertSame(SalesOrderStatus::Draft, $order->status);
        $this->assertSame('Wrong unit price', $order->return_reason);

        app(SalesOrders::class)->submit($order, $this->sales);
        $this->assertSame($trNo, $order->fresh()?->tr_no);

        Livewire::actingAs($this->manager)->test('pages::sales-orders.show', ['salesOrder' => $order->fresh()])
            ->call('approve');

        $order->refresh();
        $this->assertSame(SalesOrderStatus::Approved, $order->status);
        $this->assertSame($this->manager->id, $order->approved_by);
    }

    public function test_sales_staff_cannot_approve_and_submitted_forms_cannot_be_edited(): void
    {
        $order = $this->draft();
        app(SalesOrders::class)->submit($order, $this->sales);

        Livewire::actingAs($this->sales)->test('pages::sales-orders.show', ['salesOrder' => $order])
            ->call('approve')
            ->assertForbidden();

        $this->actingAs($this->sales)->get(route('sales-orders.edit', $order))->assertForbidden();
    }

    public function test_approving_a_linked_tr_completes_the_openings_tr_task(): void
    {
        $franchisee = Franchisee::factory()->create();
        $outlet = Outlet::factory()->franchise($franchisee)->create(['stage' => OutletStage::Pipeline, 'opened_at' => null]);
        $opening = app(OpeningWorkflow::class)->start($outlet, $this->manager);

        $order = $this->draft();
        $order->update(['outlet_id' => $outlet->id, 'franchisee_id' => $franchisee->id]);
        app(SalesOrders::class)->submit($order, $this->sales);
        app(SalesOrders::class)->approve($order->fresh() ?? $order, $this->manager);

        $task = $opening->tasks()->where('code', 'tr-form')->firstOrFail();
        $this->assertSame(TaskStatus::Done, $task->status);
        $this->assertSame($order->fresh()?->tr_no, $task->reference);
        // The tasks after it open.
        $this->assertSame(TaskStatus::Open, $opening->tasks()->where('code', 'deposit')->firstOrFail()->status);
    }

    public function test_a_tr_approved_before_the_opening_starts_completes_the_task_at_start(): void
    {
        $franchisee = Franchisee::factory()->create();
        $outlet = Outlet::factory()->franchise($franchisee)->create(['stage' => OutletStage::Pipeline, 'opened_at' => null]);
        $order = $this->draft();
        $order->update(['outlet_id' => $outlet->id]);
        app(SalesOrders::class)->submit($order, $this->sales);
        app(SalesOrders::class)->approve($order->fresh() ?? $order, $this->manager);

        $opening = app(OpeningWorkflow::class)->start($outlet->fresh() ?? $outlet, $this->manager);

        $this->assertSame(TaskStatus::Done, $opening->tasks()->where('code', 'tr-form')->firstOrFail()->status);
    }

    public function test_customer_confirmation_and_signed_copy_are_recorded(): void
    {
        $order = $this->draft();
        app(SalesOrders::class)->submit($order, $this->sales);
        app(SalesOrders::class)->approve($order->fresh() ?? $order, $this->manager);

        Livewire::actingAs($this->sales)->test('pages::sales-orders.show', ['salesOrder' => $order->fresh()])
            ->call('openConfirmation')
            ->set('confirmed_at', '2026-12-16')
            ->call('saveConfirmation')
            ->assertHasNoErrors()
            ->set('files', [UploadedFile::fake()->create('signed.pdf', 100, 'application/pdf')])
            ->call('upload')
            ->assertHasNoErrors();

        $order->refresh();
        $this->assertSame('Tan Ah Kow', $order->confirmed_by_name);
        $this->assertSame('2026-12-16', $order->confirmed_at?->toDateString());
        $this->assertCount(1, $order->files);
        $this->actingAs($this->sales)->get(route('sales-orders.files.show', $order->files->first()))->assertOk();
    }

    public function test_print_view_shows_the_form_like_the_paper_one(): void
    {
        $this->laundryBar->update(['bank_accounts' => "Hong Leong Bank 1111\nMaybank 2222"]);
        $order = $this->draft();
        app(SalesOrders::class)->submit($order, $this->sales);

        $this->actingAs($this->sales)->get(route('sales-orders.print', $order))
            ->assertOk()
            ->assertSee('SALES CONFIRMATION ORDER')
            ->assertSee('CITY COIN LAUNDRY SDN BHD')
            ->assertSee((string) $order->fresh()?->tr_no)
            ->assertSee('Hong Leong Bank 1111 / Maybank 2222')
            ->assertSee('Chemical Vending Machine')
            ->assertSee('25,001.00');
    }

    public function test_pages_are_only_for_sales_roles(): void
    {
        $this->actingAs($this->sales)->get(route('sales-orders.index'))->assertOk();
        $this->actingAs($this->sales)->get(route('sales-orders.create'))->assertOk();
        $this->actingAs($this->manager)->get(route('admin.sales-companies'))->assertOk();
        $this->actingAs($this->sales)->get(route('admin.sales-companies'))->assertForbidden();
        $this->actingAs(User::factory()->role('staff')->create())->get(route('sales-orders.index'))->assertForbidden();
        $this->actingAs(User::factory()->franchiseOwner()->create())->get(route('sales-orders.index'))->assertForbidden();
    }
}
